<?php

declare(strict_types=1);

namespace App\Event;

class BanSettings
{
    /** Extra factions on every ballot, these only count when there is a tie */
    public const BACKUP_VOTES = 2;

    public function __construct(
        /** For the whole group if it's a vote, otherwise for each player */
        public readonly int $count,
        public readonly VoteScope $scope = VoteScope::SHARED,
        public readonly TieBreak $tieBreak = TieBreak::BACKUP,
        public readonly BanMode $mode = BanMode::VOTE,
    ) {
    }

    public function enabled(): bool
    {
        return $this->count > 0;
    }

    public function ballotSize(): int
    {
        return match (true) {
            ! $this->enabled() => 0,
            $this->mode->isVote() => $this->count + self::BACKUP_VOTES,
            default => $this->count,
        };
    }

    /** There can be less, for example if two players ban the same faction */
    public function maximumBans(int $numberOfPlayers): int
    {
        return $this->mode->isVote() ? $this->count : $this->count * $numberOfPlayers;
    }

    public function toArray(): array
    {
        return [
            'count' => $this->count,
            'scope' => $this->scope->value,
            'tie_break' => $this->tieBreak->value,
            'mode' => $this->mode->value,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self(
            $data['count'],
            VoteScope::from($data['scope']),
            TieBreak::from($data['tie_break']),
            BanMode::from($data['mode'] ?? BanMode::VOTE->value),
        );
    }
}
