<?php

declare(strict_types=1);

namespace App\Event;

class BanResult
{
    public const DECIDED_BY_BACKUP = 'backup';
    public const DECIDED_BY_RANKING = 'ranking';
    public const DECIDED_BY_RANDOM = 'random';
    public const DECIDED_BY_SPLIT = 'split';
    public const DECIDED_BY_BACKUP_AND_SPLIT = 'backup_split';

    public function __construct(
        /** @var array<string> $banned */
        public readonly array $banned,
        /** @var array<array{faction: string, votes: int, backups: int}> $tally */
        public readonly array $tally = [],
        /** @var array<string> $tied factions that were tied for the last ban(s) */
        public readonly array $tied = [],
        /** what settled the tie, null if there was none */
        public readonly ?string $decidedBy = null,
    ) {
    }

    public function toArray(): array
    {
        return [
            'banned' => $this->banned,
            'tally' => $this->tally,
            'tied' => $this->tied,
            'decided_by' => $this->decidedBy,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self($data['banned'], $data['tally'], $data['tied'], $data['decided_by']);
    }
}
