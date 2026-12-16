<?php

declare(strict_types=1);

namespace App\Game;

class GamePlayer
{
    public function __construct(
        public readonly string $id,
        public readonly string $name,
        public readonly string $faction,
        public readonly ?string $team = null,
    ) {
    }

    public static function fromJson(array $data): self
    {
        return new self($data['id'], $data['name'], $data['faction'], $data['team'] ?? null);
    }

    public function toArray(): array
    {
        return ['id' => $this->id, 'name' => $this->name, 'faction' => $this->faction, 'team' => $this->team];
    }
}