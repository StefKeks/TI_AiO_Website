<?php

declare(strict_types=1);

namespace App\Event\Commands;

use App\Draft\Commands\GenerateDraft;
use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Draft;
use App\Draft\DraftId;
use App\Draft\Player;
use App\Draft\PlayerId;
use App\Draft\Secrets;
use App\Event\BanMode;
use App\Event\BanResult;
use App\Event\BanTally;
use App\Event\Event;
use App\Event\EventPlayer;
use App\Event\EventTable;
use App\Event\TieBreak;
use App\Event\VoteScope;
use App\Shared\Command;
use App\TwilightImperium\Faction;

/**
 * Counts the votes and creates the draft of each table that is done voting.
 * This only changes the event, saving it is up to the caller.
 */
class OpenTables implements Command
{
    public function __construct(
        private readonly Event $event,
        /** Don't wait for players that haven't voted yet */
        private readonly bool $force = false,
        /** Number of the only table to open, the others keep waiting */
        private readonly ?int $onlyTable = null,
    ) {
    }

    public function handle(): void
    {
        $closed = array_values(array_filter($this->event->tables, fn (EventTable $t) => ! $t->isOpen() && in_array($this->onlyTable, [null, $t->number], true)));
        if (empty($closed) || $this->event->isSeating()) {
            return;
        }

        $bans = $this->event->bans;

        if (! $bans->enabled()) {
            foreach ($closed as $table) {
                $this->open($table, null);
            }
        } elseif ($bans->scope == VoteScope::TABLE) {
            foreach ($closed as $table) {
                if ($this->isReady($this->event->playersAt($table))) {
                    $ballots = $this->takeBallots($table->number);
                    $table->galacticEventVotes = $this->countGalacticEventVotes($ballots);
                    $this->open($table, $this->result($ballots, $this->event->playersAt($table)));
                }
            }
        } elseif ($this->isReady($this->event->players)) {
            $ballots = $this->takeBallots(null);
            // there's nothing to divide with a single table, or if there can't be a tie
            $results = $bans->tieBreak == TieBreak::BACKUP || count($closed) == 1 || ! $bans->mode->isVote()
                ? array_fill(0, count($closed), $this->result($ballots, $this->event->players))
                : $this->tally($ballots)->splitResults(count($closed), $bans->tieBreak == TieBreak::BOTH);

            foreach ($closed as $i => $table) {
                $table->galacticEventVotes = $this->countGalacticEventVotes($ballots);
                $this->open($table, $results[$i]);
            }
        }
    }

    /** @param array<EventPlayer> $players */
    private function isReady(array $players): bool
    {
        return $this->force || array_all($players, fn (EventPlayer $p) => $p->voted);
    }

    /** Ballots are thrown away once they're counted */
    private function takeBallots(?int $table): array
    {
        $counted = array_filter($this->event->ballots, fn (array $b) => $b['table'] === $table);
        $this->event->ballots = array_values(array_diff_key($this->event->ballots, $counted));

        return $counted;
    }

    private function tally(array $ballots): BanTally
    {
        $bans = $this->event->bans;

        return new BanTally(array_column($ballots, 'ranking'), $bans->count, $bans->mode == BanMode::WEIGHTED);
    }

    /** @param array<EventPlayer> $players everyone who could vote */
    private function result(array $ballots, array $players): BanResult
    {
        return match ($this->event->bans->mode) {
            BanMode::TURNS => new BanResult($this->event->bansOf($players)),
            // several players can ban the same faction, because they don't know that
            BanMode::SECRET => new BanResult(array_values(array_unique(array_merge(...array_column($ballots, 'ranking'))))),
            default => $this->tally($ballots)->result(),
        };
    }

    /** @return array<string, array{accept: int, decline: int}> */
    private function countGalacticEventVotes(array $ballots): array
    {
        $votes = [];
        foreach ($this->event->proposedGalacticEvents as $id) {
            $accept = count(array_filter($ballots, fn (array $b) => $b['galactic_events'][$id]));
            $votes[$id] = ['accept' => $accept, 'decline' => count($ballots) - $accept];
        }

        return $votes;
    }

    private function open(EventTable $table, ?BanResult $banResult): void
    {
        $settings = $this->event->settingsFor($table);
        $settings->galacticEvents = [...$settings->galacticEvents, ...$table->acceptedGalacticEvents()];
        $banned = $banResult->banned ?? [];
        if ($this->event->factionPool === null) {
            $factions = (new GenerateFactionPool($settings->withNewSeed($this->event->factionSeed), $banned))->handle();
        } else {
            $factions = array_values(array_filter(
                $this->event->votableFactions(),
                fn (Faction $f) => ! in_array($f->name, $banned, true),
            ));
            $settings->numberOfFactions = count($factions);
        }

        // generating factions used a fixed seed, without this every table would get the same player order
        mt_srand();

        [$players, $secrets] = $this->carryOverClaims($table, (new GenerateDraft($settings))->generatePlayerData());

        $draft = new Draft(
            DraftId::generate(),
            false,
            $players,
            $settings,
            $secrets,
            $this->event->slices,
            $factions,
            [],
            PlayerId::fromString(array_key_first($players)),
            $this->event->id,
            $banned,
        );
        app()->repository->save($draft);

        $table->draftId = $draft->id;
        $table->banResult = $banResult;
    }

    /**
     * Players keep their id and passkey, so whoever voted doesn't have to claim their name again
     *
     * @param array<string, Player> $draftPlayers
     * @return array{array<string, Player>, Secrets}
     */
    private function carryOverClaims(EventTable $table, array $draftPlayers): array
    {
        $players = [];
        $atThisTable = array_flip(array_map(fn (EventPlayer $p) => $p->id->value, $this->event->playersAt($table)));
        $secrets = new Secrets(
            $this->event->secrets->adminSecret,
            [],
            array_intersect_key($this->event->secrets->playerPasswords, $atThisTable),
            array_values(array_filter($this->event->secrets->tableAdmins, fn (string $id) => isset($atThisTable[$id]))),
        );

        foreach ($draftPlayers as $draftPlayer) {
            foreach ($this->event->playersAt($table) as $eventPlayer) {
                if ($eventPlayer->name !== $draftPlayer->name) {
                    continue;
                }

                $players[$eventPlayer->id->value] = new Player(
                    $eventPlayer->id,
                    $eventPlayer->name,
                    $eventPlayer->claimed,
                    team: $draftPlayer->team,
                );

                $secret = $this->event->secrets->secretById($eventPlayer->id);
                if ($secret != null) {
                    $secrets->playerSecrets[$eventPlayer->id->value] = $secret;
                }
            }
        }

        return [$players, $secrets];
    }
}
