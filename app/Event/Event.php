<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Name;
use App\Draft\PlayerId;
use App\Draft\Secrets;
use App\Draft\Seed;
use App\Draft\Settings;
use App\Draft\Slice;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\Faction;
use App\TwilightImperium\GalacticEvent;
use App\TwilightImperium\Tile;
use Random\Randomizer;

/**
 * One or more tables that draft from the same slices and factions, optionally after a ban vote.
 */
class Event
{
    public function __construct(
        public readonly string $id,
        public readonly Secrets $secrets,
        /** Draft settings, containing the names of the players at every table */
        public readonly Settings $settings,
        public readonly BanSettings $bans,
        /** @var array<string, EventPlayer> $players */
        public array $players,
        /** @var array<EventTable> $tables */
        public array $tables,
        /** @var array<Slice> $slices */
        public array $slices,
        public Seed $factionSeed,
        /** @var array<string> $proposedGalacticEvents ids of randomly drawn events that players vote on */
        public readonly array $proposedGalacticEvents = [],
        /**
         * Votes that haven't been counted yet. These can't be traced back to a player:
         * they contain no names, and their order is shuffled.
         *
         * @var array<array{table: ?int, ranking: array<string>, galactic_events: array<string, bool>}> $ballots
         */
        public array $ballots = [],
        /**
         * Names of the factions that were drawn before the vote, the ones that aren't banned are in the draft.
         * Without a vote there are none. That's also the case for events from before factions were drawn first:
         * there you can ban any faction, and the banned ones are replaced.
         *
         * @var ?array<string> $factionPool
         */
        public readonly ?array $factionPool = null,
        /** @var array<string> $banOrder player ids, only if players ban in turns */
        public readonly array $banOrder = [],
    ) {
    }

    /** @return array<EventPlayer> in the order in which names were entered */
    public function playersAt(EventTable $table): array
    {
        $order = array_flip($this->settings->playerNames);
        $players = array_filter($this->players, fn (EventPlayer $p) => $p->table == $table->number);
        usort($players, fn (EventPlayer $a, EventPlayer $b) => $order[$a->name] <=> $order[$b->name]);

        return $players;
    }

    /** Whether players can still be moved. Nothing else starts until that's done. */
    public function isSeating(): bool
    {
        return array_any($this->tables, fn (EventTable $t) => ! $t->locked);
    }

    /** Teams that were entered in pairs always sit at the same table */
    public function hasPresetTeams(): bool
    {
        return $this->settings->allianceTeamMode == AllianceTeamMode::PRESET;
    }

    public function settingsFor(EventTable $table): Settings
    {
        $name = count($this->tables) > 1
            ? new Name($this->settings->name . ' - Table ' . $table->number)
            : $this->settings->name;

        return $this->settings->forTable(
            array_map(fn (EventPlayer $p) => $p->name, $this->playersAt($table)),
            $name,
        );
    }

    /** @return array<Faction> */
    public function votableFactions(): array
    {
        if (! $this->bans->enabled()) {
            return [];
        }

        return $this->factionPool === null
            ? (new GenerateFactionPool($this->settings))->candidates()
            : array_map(fn (string $name) => Faction::all()[$name], $this->factionPool);
    }

    public function claim(PlayerId $id, ?string $password = null): string
    {
        $player = $this->playerBeforeDraft($id);

        if (! $this->secrets->checkPassword($id, $password)) {
            throw new EventException(t('Wrong password'), 403);
        }

        // the password also works to continue on another device
        $existingSecret = $this->secrets->secretById($id);
        if ($player->claimed && $this->secrets->hasPassword($id) && $existingSecret != null) {
            return $existingSecret;
        }
        if ($player->claimed) {
            throw EventException::invalid(t('This player has already been claimed'));
        }
        $player->claimed = true;
        $this->secrets->setPassword($id, $password);

        return $this->secrets->generateSecretForPlayer($id);
    }

    public function unclaim(PlayerId $id, ?string $secret, ?string $adminSecret): void
    {
        $player = $this->playerBeforeDraft($id);
        if (! $this->isAdminOf($player->table, $adminSecret) && ! $this->secrets->checkPlayerSecret($id, $secret)) {
            throw EventException::notAllowed();
        }
        // $player->voted is kept on purpose, so that nobody gets to vote twice
        $player->claimed = false;
        $this->secrets->removeSecretForPlayer($id);
    }

    /** Table admins only have a say at their own table */
    public function isAdminOf(int $table, ?string $secret): bool
    {
        if ($this->secrets->checkAdminSecret($secret)) {
            return true;
        }
        $playerId = $secret != null ? $this->secrets->playerIdBySecret($secret) : null;

        return $playerId != null
            && $this->secrets->isTableAdmin($playerId)
            && $this->players[$playerId->value]->table == $table;
    }

    /**
     * Two players trade places, so that all tables keep the same size
     *
     * @param int $table where the player is at the moment, in case someone else is moving players as well
     */
    public function swapPlayers(PlayerId $id, PlayerId $otherId, int $table, int $otherTable, ?string $adminSecret): void
    {
        if (! $this->isAdminOfAnyTable($adminSecret)) {
            throw EventException::notAllowed();
        }
        if (! $this->isSeating()) {
            throw EventException::invalid(t('The tables are locked in, players can\'t be moved anymore'));
        }

        $player = $this->players[$id->value] ?? throw EventException::invalid(t('Player not found'));
        $other = $this->players[$otherId->value] ?? throw EventException::invalid(t('Player not found'));
        if ($player->table != $table || $other->table != $otherTable) {
            throw EventException::invalid(t('Someone else has just moved one of these players, please try again'));
        }
        if ($table == $otherTable) {
            throw EventException::invalid(t('These players are already at the same table'));
        }
        foreach ($this->tables as $t) {
            if ($t->locked && in_array($t->number, [$table, $otherTable], true)) {
                throw EventException::invalid(t('Table %s is already locked in', $t->number));
            }
        }

        $hadAdmin = array_filter([$table, $otherTable], $this->hasAdminAt(...));
        $teams = [$otherTable => $this->teamOf($player), $table => $this->teamOf($other)];
        foreach ($teams as $number => $team) {
            foreach ($team as $member) {
                $member->table = $number;
            }
        }
        foreach ($hadAdmin as $number) {
            if (! $this->hasAdminAt($number)) {
                throw EventException::invalid(t('Table %s would be left without an admin, so swap them with another admin', $number));
            }
        }
    }

    /** @return array<EventPlayer> everyone who has to move along, including the player */
    private function teamOf(EventPlayer $player): array
    {
        if (! $this->hasPresetTeams()) {
            return [$player];
        }
        foreach (array_chunk($this->settings->playerNames, 2) as $names) {
            if (in_array($player->name, $names, true)) {
                return array_filter($this->players, fn (EventPlayer $p) => in_array($p->name, $names, true));
            }
        }

        return [$player];
    }

    private function hasAdminAt(int $table): bool
    {
        return array_any($this->players, fn (EventPlayer $p) => $p->table == $table && $this->secrets->isTableAdmin($p->id));
    }

    private function isAdminOfAnyTable(?string $secret): bool
    {
        return array_any($this->tables, fn (EventTable $t) => $this->isAdminOf($t->number, $secret));
    }

    /** @param ?int $number null for all tables, only the organiser can do that */
    public function lockTables(?int $number, bool $locked, ?string $adminSecret): void
    {
        if ($number === null ? ! $this->secrets->checkAdminSecret($adminSecret) : ! $this->isAdminOf($number, $adminSecret)) {
            throw EventException::notAllowed();
        }
        if (! $this->isSeating()) {
            throw EventException::invalid(t('All tables are already locked in'));
        }

        $tables = array_filter($this->tables, fn (EventTable $t) => in_array($number, [null, $t->number], true));
        if ($tables == []) {
            throw EventException::invalid(t('Table not found'));
        }
        foreach ($tables as $table) {
            $table->locked = $locked;
        }
    }

    /** @return array<string> ids of the players whose turn it is: one, or one for each table that has its own bans */
    public function currentBanners(): array
    {
        if ($this->bans->mode != BanMode::TURNS || $this->isSeating()) {
            return [];
        }

        $open = array_map(fn (EventTable $t) => $t->number, array_filter($this->tables, fn (EventTable $t) => $t->isOpen()));
        $current = [];
        foreach ($this->banOrder as $id) {
            $player = $this->players[$id];
            if (! $player->voted && ! in_array($player->table, $open, true)) {
                $current[$this->bans->scope == VoteScope::TABLE ? $player->table : 0] ??= $id;
            }
        }

        return array_values($current);
    }

    /**
     * @param array<EventPlayer> $players
     * @return array<string> factions that were banned in turns
     */
    public function bansOf(array $players): array
    {
        return array_merge(...array_values(array_map(fn (EventPlayer $p) => $p->bans, $players)));
    }

    /**
     * @param mixed $ranking faction names
     * @param mixed $galacticEvents 'accept' or 'decline' for each proposed event
     * @param bool $pass don't ban anything, only possible if everyone has their own bans
     * @param ?string $adminSecret if players ban in turns, admins can do it for someone who isn't there
     */
    public function vote(
        PlayerId $id,
        ?string $secret,
        mixed $ranking,
        mixed $galacticEvents = [],
        bool $pass = false,
        ?string $adminSecret = null,
    ): void {
        $player = $this->playerBeforeDraft($id);
        $inTurns = $this->bans->mode == BanMode::TURNS;

        $isPlayer = $this->secrets->checkPlayerSecret($id, $secret);
        if (! $isPlayer && ! ($inTurns && $this->isAdminOf($player->table, $adminSecret))) {
            throw EventException::notAllowed();
        }
        if ($this->isSeating()) {
            throw EventException::invalid(t('This starts as soon as all tables are locked in'));
        }
        if ($player->voted) {
            throw EventException::invalid($this->bans->mode->isVote() ? t('You have already voted') : t('This player has already had their turn'));
        }
        if ($inTurns && ! in_array($id->value, $this->currentBanners(), true)) {
            throw EventException::invalid(t('It\'s someone else\'s turn to ban'));
        }

        $ranking = $pass && ! $this->bans->mode->isVote() ? [] : $this->validRanking($player, $ranking);
        // admins only take over the ban, that isn't a vote
        $galacticEventVotes = $isPlayer ? $this->validGalacticEventVotes($galacticEvents) : null;

        $player->voted = true;
        if ($inTurns) {
            $player->bans = $ranking;
        }
        if ($galacticEventVotes !== null) {
            $this->ballots[] = [
                'table' => $this->bans->scope == VoteScope::TABLE ? $player->table : null,
                'ranking' => $inTurns ? [] : $ranking,
                'galactic_events' => $galacticEventVotes,
            ];
            $this->ballots = (new Randomizer())->shuffleArray($this->ballots);
        }
    }

    /** @return array<string> */
    private function validRanking(EventPlayer $player, mixed $ranking): array
    {
        $size = $this->bans->ballotSize();
        $allowed = array_map(fn (Faction $f) => $f->name, $this->votableFactions());
        if (
            ! is_array($ranking) ||
            count($ranking) != $size ||
            count(array_filter($ranking, fn ($f) => in_array($f, $allowed, true))) != $size ||
            count(array_unique($ranking)) != $size
        ) {
            throw EventException::invalid($size == 1 ? t('Choose a faction') : t('Choose %s different factions', $size));
        }

        $sameBans = array_filter(
            $this->players,
            fn (EventPlayer $p) => $this->bans->scope == VoteScope::SHARED || $p->table == $player->table,
        );
        $taken = array_intersect($ranking, $this->bansOf($sameBans));
        if ($taken != []) {
            throw EventException::invalid(t('%s is already banned', t(reset($taken))));
        }

        return array_values($ranking);
    }

    /** @return array<string, bool> */
    private function validGalacticEventVotes(mixed $galacticEvents): array
    {
        $galacticEventVotes = [];
        foreach ($this->proposedGalacticEvents as $galacticEvent) {
            $galacticEventVotes[$galacticEvent] = match (is_array($galacticEvents) ? $galacticEvents[$galacticEvent] ?? null : null) {
                'accept' => true,
                'decline' => false,
                default => throw EventException::invalid(t('Accept or decline every galactic event')),
            };
        }

        return $galacticEventVotes;
    }

    private function playerBeforeDraft(PlayerId $id): EventPlayer
    {
        $player = $this->players[$id->value] ?? throw EventException::invalid(t('Player not found'));

        foreach ($this->tables as $table) {
            if ($table->number == $player->table && $table->isOpen()) {
                throw EventException::invalid(t('This table has already started drafting'));
            }
        }

        return $player;
    }

    /** Everything that visitors are allowed to see. So no secrets, and no uncounted votes! */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'players' => array_map(
                fn (EventPlayer $p) => [
                    ...$p->toArray(),
                    'locked' => $this->secrets->hasPassword($p->id),
                    'admin' => $this->secrets->isTableAdmin($p->id),
                ],
                array_values($this->players),
            ),
            'tables' => array_map(fn (EventTable $t) => $t->toArray(), $this->tables),
            'bans' => [...$this->bans->toArray(), 'ballot_size' => $this->bans->ballotSize()],
            'ban_order' => $this->banOrder,
            'turns' => $this->currentBanners(),
            'seating' => $this->isSeating(),
            'preset_teams' => $this->hasPresetTeams(),
            'proposed_galactic_events' => array_map(
                fn (string $id) => ['id' => $id, 'name' => t(GalacticEvent::all()[$id]->name)],
                $this->proposedGalacticEvents,
            ),
        ];
    }

    public function toFileContent(): string
    {
        return json_encode([
            'id' => $this->id,
            'secrets' => $this->secrets->toArray(),
            'config' => $this->settings->toArray(),
            'bans' => $this->bans->toArray(),
            'players' => array_map(fn (EventPlayer $p) => $p->toArray(), array_values($this->players)),
            'tables' => array_map(fn (EventTable $t) => $t->toArray(), $this->tables),
            'slices' => array_map(fn (Slice $s) => $s->tileIds(), $this->slices),
            'faction_seed' => $this->factionSeed->getValue(),
            'proposed_galactic_events' => $this->proposedGalacticEvents,
            'ballots' => $this->ballots,
            'faction_pool' => $this->factionPool,
            'ban_order' => $this->banOrder,
        ], JSON_THROW_ON_ERROR);
    }

    public static function fromJson(array $data): self
    {
        $players = [];
        foreach ($data['players'] as $playerData) {
            $players[$playerData['id']] = EventPlayer::fromJson($playerData);
        }

        $tiles = Tile::all();

        return new self(
            $data['id'],
            Secrets::fromJson($data['secrets']),
            Settings::fromJson($data['config']),
            BanSettings::fromJson($data['bans']),
            $players,
            array_map(fn (array $t) => EventTable::fromJson($t), $data['tables']),
            array_map(
                fn (array $ids) => new Slice(array_map(fn (string|int $id) => $tiles[$id], $ids)),
                $data['slices'],
            ),
            new Seed($data['faction_seed']),
            $data['proposed_galactic_events'] ?? [],
            $data['ballots'],
            $data['faction_pool'] ?? null,
            $data['ban_order'] ?? [],
        );
    }
}
