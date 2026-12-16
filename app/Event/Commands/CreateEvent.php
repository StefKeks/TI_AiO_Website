<?php

declare(strict_types=1);

namespace App\Event\Commands;

use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Commands\GenerateSlicePool;
use App\Draft\DraftId;
use App\Draft\PlayerId;
use App\Draft\Secrets;
use App\Draft\Settings;
use App\Event\BanMode;
use App\Event\BanSettings;
use App\Event\Event;
use App\Event\EventException;
use App\Event\EventPlayer;
use App\Event\EventTable;
use App\Event\VoteScope;
use App\Shared\Command;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\Faction;
use Random\Randomizer;

class CreateEvent implements Command
{
    public const MAX_TABLES = 20;
    public const MAX_PLAYERS_PER_TABLE = 8;

    public function __construct(
        /** Contains the names of all players, the other settings apply to each table */
        private readonly Settings $settings,
        private readonly int $numberOfTables,
        private readonly BanSettings $bans,
        private readonly bool $seatInOrder = false,
        private readonly ?string $adminPassword = null,
        /** @var array<string> $proposedGalacticEvents players vote on these, so this needs a ban vote */
        private readonly array $proposedGalacticEvents = [],
        /** @var array<string> $tableAdmins names of the players who are admin of their table, either nobody or at least one per table */
        private readonly array $tableAdmins = [],
        /** Admins can still move players, nothing starts until they lock in the tables */
        private readonly bool $arrangeByHand = false,
    ) {
    }

    public function handle(): Event
    {
        $this->validate();

        $secrets = new Secrets($this->adminPassword ?: Secrets::generateSecret());
        $players = [];
        $tables = [];
        // with a single table there's nowhere to move to
        $isSeating = $this->arrangeByHand && $this->numberOfTables > 1;
        foreach ($this->seatPlayers() as $i => $names) {
            $tables[] = new EventTable($i + 1, locked: ! $isSeating);
            foreach ($names as $name) {
                $player = new EventPlayer(PlayerId::generate(), $name, $i + 1);
                $players[$player->id->value] = $player;
                if (in_array($name, $this->tableAdmins, true)) {
                    $secrets->setTableAdmin($player->id, true);
                }
            }
        }

        $event = new Event(
            DraftId::generate(),
            $secrets,
            $this->settings,
            $this->bans,
            $players,
            $tables,
            // generated right away, so impossible settings don't come to light after everyone has voted
            (new GenerateSlicePool($this->settings))->handle(),
            $this->settings->seed,
            $this->proposedGalacticEvents,
            factionPool: $this->bans->enabled() ? $this->drawFactions() : null,
            banOrder: $this->bans->enabled() && $this->bans->mode == BanMode::TURNS ? $this->banOrder($players) : [],
        );

        if (! $this->bans->enabled() && ! $isSeating) {
            (new OpenTables($event))->handle();
        }

        app()->events()->create($event);

        return $event;
    }

    private function playersPerTable(): int
    {
        return intdiv(count($this->settings->playerNames), $this->numberOfTables);
    }

    /** All tables are the same size, so the first one can stand in for the others */
    private function settingsPerTable(): Settings
    {
        return $this->settings->forTable(
            array_slice($this->settings->playerNames, 0, $this->playersPerTable()),
            $this->settings->name,
        );
    }

    /**
     * @param array<string, EventPlayer> $players
     * @return array<string> player ids
     */
    private function banOrder(array $players): array
    {
        if (! $this->settings->presetDraftOrder) {
            return (new Randomizer())->shuffleArray(array_keys($players));
        }

        $order = array_flip($this->settings->playerNames);
        uasort($players, fn (EventPlayer $a, EventPlayer $b) => $order[$a->name] <=> $order[$b->name]);

        return array_keys($players);
    }

    private function maximumBans(): int
    {
        return $this->bans->maximumBans(
            $this->bans->scope == VoteScope::SHARED ? count($this->settings->playerNames) : $this->playersPerTable(),
        );
    }

    /** @return array<string> names of the factions that players vote on */
    private function drawFactions(): array
    {
        $factions = (new GenerateFactionPool($this->settingsPerTable(), bansToCome: $this->maximumBans()))->handle();

        return array_map(fn (Faction $f) => $f->name, $factions);
    }

    private function validate(): void
    {
        if ($this->numberOfTables < 1 || $this->numberOfTables > self::MAX_TABLES) {
            throw EventException::invalid(sprintf('Number of tables should be between 1 and %d', self::MAX_TABLES));
        }
        if ($this->bans->count < 0) {
            throw EventException::invalid("Number of bans can't be negative");
        }

        $names = $this->settings->playerNames;
        if (count($names) % $this->numberOfTables != 0) {
            throw EventException::invalid(
                sprintf("%d players can't be divided evenly over %d tables", count($names), $this->numberOfTables),
            );
        }
        if ($this->playersPerTable() > self::MAX_PLAYERS_PER_TABLE) {
            throw EventException::invalid(sprintf('Maximum %d players per table', self::MAX_PLAYERS_PER_TABLE));
        }
        if ($this->settings->allianceMode && $this->playersPerTable() % 2 != 0) {
            throw EventException::invalid('Alliance mode needs an even number of players at each table');
        }

        // names have to be filled in and unique across all tables, the rest is validated per table
        $this->settings->validatePlayerNames();
        $this->settingsPerTable()->validate();

        $this->validateTableAdmins();

        $left = $this->settings->numberOfFactions - $this->maximumBans();
        if ($this->bans->enabled() && $left < $this->playersPerTable()) {
            throw EventException::invalid(sprintf(
                'Not enough factions: if %d are drawn and %d of them banned, only %d are left for %d players',
                $this->settings->numberOfFactions,
                $this->maximumBans(),
                max(0, $left),
                $this->playersPerTable(),
            ));
        }
    }

    private function validateTableAdmins(): void
    {
        if (empty($this->tableAdmins)) {
            return;
        }

        if ($this->seatInOrder) {
            foreach (array_chunk($this->settings->playerNames, $this->playersPerTable()) as $i => $names) {
                if (! $this->hasAdmin($names)) {
                    throw EventException::invalid(sprintf('Choose at least one admin for table %d', $i + 1));
                }
            }
        } elseif (count(array_filter($this->groups(), $this->hasAdmin(...))) < $this->numberOfTables) {
            throw EventException::invalid(sprintf(
                'Choose at least %d admins%s, so that every table gets one',
                $this->numberOfTables,
                count($this->tableAdmins) < $this->numberOfTables ? '' : ' from different teams',
            ));
        }
    }

    /** @param array<string> $names */
    private function hasAdmin(array $names): bool
    {
        return ! empty(array_intersect($names, $this->tableAdmins));
    }

    /** @return array<array<string>> names of players that should end up at the same table */
    private function groups(): array
    {
        // preset teams are entered in pairs
        $hasPresetTeams = $this->settings->allianceTeamMode == AllianceTeamMode::PRESET;

        return array_chunk($this->settings->playerNames, $hasPresetTeams ? 2 : 1);
    }

    /** @return array<string> */
    private function shuffledNames(): array
    {
        $groups = (new Randomizer())->shuffleArray($this->groups());
        if (empty($this->tableAdmins)) {
            return array_merge(...$groups);
        }

        // every table starts with someone who is an admin, all others are divided at random
        $first = array_slice(array_filter($groups, $this->hasAdmin(...)), 0, $this->numberOfTables, true);
        $others = array_diff_key($groups, $first);
        $othersPerTable = intdiv(count($others), $this->numberOfTables);

        $names = [];
        foreach (array_values($first) as $i => $group) {
            $names = array_merge($names, $group, ...array_slice($others, $i * $othersPerTable, $othersPerTable));
        }

        return $names;
    }

    /** @return array<array<string>> player names for each table */
    private function seatPlayers(): array
    {
        $entered = $this->settings->playerNames;
        $names = $this->seatInOrder ? $entered : $this->shuffledNames();

        // within a table, stick to the order in which names were entered
        return array_map(
            fn (array $table) => array_values(
                array_filter($entered, fn (string $name) => in_array($name, $table, true)),
            ),
            array_chunk($names, $this->playersPerTable()),
        );
    }
}
