<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\PlayerId;

class EventPlayer
{
    public function __construct(
        public readonly PlayerId $id,
        public readonly string $name,
        public int $table,
        public bool $claimed = false,
        /** Or had their turn, if everyone has their own bans */
        public bool $voted = false,
        /** @var array<string> $bans only if players ban in turns, because then everyone can see it */
        public array $bans = [],
    ) {
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id->value,
            'name' => $this->name,
            'table' => $this->table,
            'claimed' => $this->claimed,
            'voted' => $this->voted,
            'bans' => $this->bans,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self(
            PlayerId::fromString($data['id']),
            $data['name'],
            $data['table'],
            $data['claimed'],
            $data['voted'],
            $data['bans'] ?? [],
        );
    }
}
