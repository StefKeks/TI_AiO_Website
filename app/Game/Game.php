<?php

declare(strict_types=1);

namespace App\Game;

use App\Draft\Draft;
use App\Draft\Player;

/**
 * Keeps track of a game that's being played after a draft. Everything that happens is saved as a list of actions,
 * and GameState works out the rest. That way anything can be undone.
 */
class Game
{
    /** Result of all actions so far */
    private ?GameState $state = null;

    public function __construct(
        /** Same as the id of the draft */
        public readonly string $id,
        /** @var array<string, GamePlayer> $players clockwise, starting with the first speaker */
        public readonly array $players,
        public readonly GameOptions $options,
        public readonly int $startedAt,
        /** @var array<array> $actions */
        private array $actions = [],
        /** Goes up with every change, including undo */
        private int $revision = 0,
    ) {
    }

    public static function fromDraft(Draft $draft, int $target, bool $clock, int $now): self
    {
        if (! $draft->isDone) {
            throw GameException::invalid(t('Finish the draft first'));
        }
        if ($target < 5 || $target > 20) {
            throw GameException::invalid(t('Play to a number of points between 5 and 20'));
        }

        $seats = array_values($draft->players);
        usort($seats, fn (Player $a, Player $b) => (int) $a->pickedPosition <=> (int) $b->pickedPosition);

        $players = [];
        foreach ($seats as $p) {
            $players[$p->id->value] = new GamePlayer($p->id->value, $p->name, $p->pickedFaction, $p->team);
        }

        return new self(
            $draft->id,
            $players,
            new GameOptions($target, $draft->settings->allianceMode, $clock, $draft->settings->galacticEvents),
            $now,
        );
    }

    public static function fromJson(array $data): self
    {
        $players = [];
        foreach ($data['players'] as $player) {
            $players[$player['id']] = GamePlayer::fromJson($player);
        }

        return new self(
            $data['id'],
            $players,
            GameOptions::fromJson($data['options']),
            $data['started_at'],
            $data['actions'],
            $data['revision'],
        );
    }

    public function toFileContent(): string
    {
        return json_encode([
            'id' => $this->id,
            'players' => array_map(fn (GamePlayer $p) => $p->toArray(), array_values($this->players)),
            'options' => $this->options->toArray(),
            'started_at' => $this->startedAt,
            'actions' => $this->actions,
            'revision' => $this->revision,
        ], JSON_THROW_ON_ERROR);
    }

    public function revision(): int
    {
        return $this->revision;
    }

    /** Recognises whether anything has changed, even if someone starts over */
    public function version(): string
    {
        return $this->startedAt . '-' . $this->revision;
    }

    public function state(): GameState
    {
        if ($this->state == null) {
            $this->state = new GameState($this->players, $this->options, $this->startedAt);
            foreach ($this->actions as $action) {
                $this->state->apply($action, true);
            }
        }

        return clone $this->state;
    }

    /**
     * @param array $action type and parameters
     * @param string $by name of whoever is doing this
     * @param bool $confirmed do it, even if it looks like a mistake
     */
    public function act(array $action, string $by, int $now, bool $confirmed = false): void
    {
        $action = [...$action, 'by' => $by, 'at' => $now];
        $state = $this->state();
        // throws an exception if this isn't possible
        $state->apply($action, $confirmed);

        $this->state = $state;
        $this->actions[] = $action;
        $this->revision++;
    }

    public function undo(int $revision): void
    {
        if ($revision != $this->revision) {
            throw GameException::outdated();
        }
        if (empty($this->actions)) {
            throw GameException::invalid(t('There is nothing to undo'));
        }

        array_pop($this->actions);
        $this->state = null;
        $this->revision++;
    }
}