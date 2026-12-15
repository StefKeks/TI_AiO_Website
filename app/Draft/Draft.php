<?php

declare(strict_types=1);

namespace App\Draft;

use App\TwilightImperium\Faction;
use App\TwilightImperium\Tile;

class Draft
{
    public function __construct(
        // @todo implement DraftId value object
        public string   $id,
        public bool     $isDone,
        /** @var array<string, Player> $players */
        public array    $players,
        public Settings $settings,
        public Secrets  $secrets,
        /** @var array<Slice> $slicePool */
        public array $slicePool,
        /** @var array<Faction> $factionPool */
        public array $factionPool,
        /** @var array<Pick> $log */
        public array $log = [],
        public ?PlayerId $currentPlayerId = null,
        /** Only set if this draft is one of the tables of an event */
        public readonly ?string $eventId = null,
        /** @var array<string> $bannedFactions */
        public readonly array $bannedFactions = [],
        /** Unix timestamp, null until the first pick: players might open the draft days in advance */
        public ?int $turnStartedAt = null,
    ) {
    }

    public static function fromJson($data)
    {
        /**
         * @var array<string, Player>
         */
        $players = array_reduce($data['draft']['players'], function ($players, $playerData) {
            $player = Player::fromJson($playerData);
            $players[$player->id->value] = $player;

            return $players;
        }, []);

        return new self(
            $data['id'],
            $data['done'],
            $players,
            Settings::fromJson($data['config']),
            Secrets::fromJson($data['secrets']),
            self::slicesFromJson($data['slices']),
            self::factionsFromJson($data['factions']),
            array_map(fn ($logData) => Pick::fromJson($logData), $data['draft']['log']),
            $data['draft']['current'] != null ? PlayerId::fromString($data['draft']['current']) : null,
            $data['event'] ?? null,
            $data['banned_factions'] ?? [],
            $data['turn_started_at'] ?? null,
        );
    }

    /**
     * @return array<Slice>
     */
    private static function slicesFromJson($slicesData): array
    {
        $allTiles = Tile::all();

        return array_map(function (array $sliceData) use ($allTiles) {
            $tiles = array_map(
                fn (string|int $tileId) => $allTiles[$tileId],
                $sliceData['tiles'],
            );

            return new Slice($tiles);
        }, $slicesData);
    }

    /**
     * @return array<Faction>
     */
    private static function factionsFromJson($factionNames): array
    {
        $allFactions = Faction::all();

        return array_map(function (string $name) use ($allFactions) {
            return $allFactions[$name];
        }, $factionNames);
    }

    public function toFileContent(): string
    {
        return json_encode($this->toArray(true));
    }

    public function toArray($includeSecrets = false): array
    {
        $data = [
            'id' => $this->id,
            'done' => $this->isDone,
            'config' => $this->settings->toArray(),
            'draft' => [
                'players' => array_map(fn (Player $player) => $player->toArray(), $this->players),
                'log' => array_map(fn (Pick $pick) => $pick->toArray(), $this->log),
                'current' => $this->currentPlayerId?->value,
            ],
            'factions' => array_map(fn (Faction $f) => $f->name, $this->factionPool),
            'slices' => array_map(fn (Slice $s) => ['tiles' => $s->tileIds()], $this->slicePool),
        ];

        if (! empty($this->secrets->playerPasswords)) {
            // only tells who has a password, not what it is
            $data['locked_players'] = array_keys($this->secrets->playerPasswords);
        }

        if ($this->eventId != null) {
            $data['event'] = $this->eventId;
            $data['banned_factions'] = $this->bannedFactions;
        }

        if ($this->turnStartedAt != null) {
            $data['turn_started_at'] = $this->turnStartedAt;
            // the clock of a visitor might be off, so this tells them how long it has been
            $data['turn_seconds'] = max(0, time() - $this->turnStartedAt);
        }

        if ($includeSecrets) {
            $data['secrets'] = $this->secrets->toArray();
        }

        return $data;
    }

    public function updateCurrentPlayer(): void
    {
        $doneSteps = count($this->log);
        $snakeDraft = array_merge(array_keys($this->players), array_keys(array_reverse($this->players)));

        if (count($this->log) >= (count($this->players) * 3)) {
            $this->isDone = true;
            $this->currentPlayerId = null;
        } else {
            $this->isDone = false;
            $this->currentPlayerId = PlayerId::fromString($snakeDraft[$doneSteps % count($snakeDraft)]);
        }

        $this->turnStartedAt = $this->isDone || empty($this->log) ? null : time();
    }

    public function canRegenerate(): bool
    {
        return empty($this->log);
    }

    public function playerById(PlayerId $id): Player
    {
        foreach ($this->players as $p) {
            if ($p->id->equals($id)) {
                return $p;
            }
        }

        throw new \Exception('No player found with id ' . $id->value);
    }

    public function updatePlayerData(Player $newPlayerData): void
    {
        if (! isset($this->players[$newPlayerData->id->value])) {
            throw new \Exception('No player found with id ' . $newPlayerData->id->value);
        }

        $this->players[$newPlayerData->id->value] = $newPlayerData;
    }

}