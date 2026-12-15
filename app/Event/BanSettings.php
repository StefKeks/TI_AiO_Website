<?php

declare(strict_types=1);

namespace App\Event;

class BanSettings
{
    /** Extra factions on every ballot, these only count when there is a tie */
    public const BACKUP_VOTES = 2;

    public function __construct(
        public readonly int $count,
        public readonly VoteScope $scope = VoteScope::SHARED,
        public readonly TieBreak $tieBreak = TieBreak::BACKUP,
    ) {
    }

    public function enabled(): bool
    {
        return $this->count > 0;
    }

    public function ballotSize(): int
    {
        return $this->enabled() ? $this->count + self::BACKUP_VOTES : 0;
    }

    public function toArray(): array
    {
        return [
            'count' => $this->count,
            'scope' => $this->scope->value,
            'tie_break' => $this->tieBreak->value,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self($data['count'], VoteScope::from($data['scope']), TieBreak::from($data['tie_break']));
    }
}
