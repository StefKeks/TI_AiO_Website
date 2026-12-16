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
    ) {
    }

    /** @return array<EventPlayer> */
    public function playersAt(EventTable $table): array
    {
        return array_values(array_filter($this->players, fn (EventPlayer $p) => $p->table == $table->number));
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
        return $this->bans->enabled() ? (new GenerateFactionPool($this->settings))->candidates() : [];
    }

    public function claim(PlayerId $id, ?string $password = null): string
    {
        $player = $this->playerBeforeDraft($id);

        if (! $this->secrets->checkPassword($id, $password)) {
            throw new EventException('Wrong password', 403);
        }

        // the password also works to continue on another device
        $existingSecret = $this->secrets->secretById($id);
        if ($player->claimed && $this->secrets->hasPassword($id) && $existingSecret != null) {
            return $existingSecret;
        }
        if ($player->claimed) {
            throw EventException::invalid('This player has already been claimed');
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
     * @param mixed $ranking faction names
     * @param mixed $galacticEvents 'accept' or 'decline' for each proposed event
     */
    public function vote(PlayerId $id, ?string $secret, mixed $ranking, mixed $galacticEvents = []): void
    {
        $player = $this->playerBeforeDraft($id);

        if (! $this->secrets->checkPlayerSecret($id, $secret)) {
            throw EventException::notAllowed();
        }
        if ($player->voted) {
            throw EventException::invalid('You have already voted');
        }

        $size = $this->bans->ballotSize();
        $allowed = array_map(fn (Faction $f) => $f->name, $this->votableFactions());
        if (
            ! is_array($ranking) ||
            count($ranking) != $size ||
            count(array_filter($ranking, fn ($f) => in_array($f, $allowed, true))) != $size ||
            count(array_unique($ranking)) != $size
        ) {
            throw EventException::invalid(sprintf('Choose %d different factions', $size));
        }

        $galacticEventVotes = [];
        foreach ($this->proposedGalacticEvents as $galacticEvent) {
            $galacticEventVotes[$galacticEvent] = match (is_array($galacticEvents) ? $galacticEvents[$galacticEvent] ?? null : null) {
                'accept' => true,
                'decline' => false,
                default => throw EventException::invalid('Accept or decline every galactic event'),
            };
        }

        $player->voted = true;
        $this->ballots[] = [
            'table' => $this->bans->scope == VoteScope::TABLE ? $player->table : null,
            'ranking' => array_values($ranking),
            'galactic_events' => $galacticEventVotes,
        ];
        $this->ballots = (new Randomizer())->shuffleArray($this->ballots);
    }

    private function playerBeforeDraft(PlayerId $id): EventPlayer
    {
        $player = $this->players[$id->value] ?? throw EventException::invalid('Player not found');

        foreach ($this->tables as $table) {
            if ($table->number == $player->table && $table->isOpen()) {
                throw EventException::invalid('This table has already started drafting');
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
            'proposed_galactic_events' => array_map(
                fn (string $id) => ['id' => $id, 'name' => GalacticEvent::all()[$id]->name],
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
        );
    }
}
