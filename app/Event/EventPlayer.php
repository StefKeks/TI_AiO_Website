<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\PlayerId;

class EventPlayer
{
    public function __construct(
        public readonly PlayerId $id,
        public readonly string $name,
        public readonly int $table,
        public bool $claimed = false,
        public bool $voted = false,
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
        );
    }
}
