<?php

declare(strict_types=1);

namespace App\Game;

class GameOptions
{
    /** Points the ally of the winner needs at least */
    public const ALLY_TARGET = 10;

    public function __construct(
        public readonly int $target,
        public readonly bool $alliance = false,
        public readonly bool $clock = true,
        /** @var array<string> $galacticEvents ids */
        public readonly array $galacticEvents = [],
    ) {
    }

    /** All objectives are revealed from the start, and the game only ends after the status phase */
    public function civilizedSociety(): bool
    {
        return in_array('civilized_society', $this->galacticEvents);
    }

    public static function fromJson(array $data): self
    {
        return new self($data['target'], $data['alliance'], $data['clock'], $data['galactic_events']);
    }

    public function toArray(): array
    {
        return [
            'target' => $this->target,
            'alliance' => $this->alliance,
            'clock' => $this->clock,
            'galactic_events' => $this->galacticEvents,
        ];
    }
}