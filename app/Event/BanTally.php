<?php

declare(strict_types=1);

namespace App\Event;

use Random\Randomizer;

/**
 * Counts ranked ballots. The first {banCount} factions on a ballot are ban votes, the rest are backups.
 *
 * Factions are ordered by ban votes. Ties are settled by backup votes, then by how high the
 * faction was ranked across all ballots, and if all else fails by a random draw.
 */
class BanTally
{
    /** @var array<array{faction: string, votes: int, backups: int, points: int}> */
    private readonly array $standings;

    /**
     * @param array<array<string>> $ballots
     */
    public function __construct(
        array $ballots,
        private readonly int $banCount,
    ) {
        $standings = [];

        foreach ($ballots as $ballot) {
            foreach (array_values($ballot) as $i => $faction) {
                $standings[$faction] ??= ['faction' => $faction, 'votes' => 0, 'backups' => 0, 'points' => 0];
                $standings[$faction][$i < $this->banCount ? 'votes' : 'backups']++;
                $standings[$faction]['points'] += count($ballot) - $i;
            }
        }

        // Sorting is stable, so shuffling first means that full ties end up in a random order.
        // Randomizer is used because the global generator may have been seeded by the draft.
        $standings = (new Randomizer())->shuffleArray(array_values($standings));
        usort($standings, fn (array $a, array $b) => $this->rank($b) <=> $this->rank($a));

        $this->standings = $standings;
    }

    /** One result, for everyone who voted */
    public function result(): BanResult
    {
        return new BanResult(
            $this->names(array_slice($this->standings, 0, $this->banCount)),
            $this->publicTally(),
            $this->names($this->tied()),
            $this->decidedBy(),
        );
    }

    /**
     * Divide the tied factions over the tables. Factions that weren't tied are banned everywhere.
     *
     * @return array<int, BanResult> one for each table, starting at 0
     */
    public function splitResults(int $numberOfTables): array
    {
        $tied = $this->names($this->tied());

        if (empty($tied)) {
            return array_fill(0, $numberOfTables, $this->result());
        }

        $cutoff = $this->standings[$this->banCount]['votes'];
        $bannedEverywhere = $this->names(array_filter($this->standings, fn (array $s) => $s['votes'] > $cutoff));
        $openSpots = $this->banCount - count($bannedEverywhere);

        $results = [];
        for ($table = 0; $table < $numberOfTables; $table++) {
            $banned = $bannedEverywhere;
            for ($i = 0; $i < $openSpots; $i++) {
                $banned[] = $tied[($table * $openSpots + $i) % count($tied)];
            }
            $results[] = new BanResult($banned, $this->publicTally(), $tied, BanResult::DECIDED_BY_SPLIT);
        }

        return $results;
    }

    /** @return array<int> */
    private function rank(array $standing): array
    {
        return [$standing['votes'], $standing['backups'], $standing['points']];
    }

    /** Factions with the same number of votes, where only some of them can be banned */
    private function tied(): array
    {
        if (! isset($this->standings[$this->banCount])) {
            return [];
        }

        $cutoff = $this->standings[$this->banCount]['votes'];
        if ($this->standings[$this->banCount - 1]['votes'] != $cutoff) {
            return [];
        }

        return array_values(array_filter($this->standings, fn (array $s) => $s['votes'] == $cutoff));
    }

    /** What made the difference between the last banned faction and the first one to escape */
    private function decidedBy(): ?string
    {
        if (empty($this->tied())) {
            return null;
        }

        $last = $this->standings[$this->banCount - 1];
        $next = $this->standings[$this->banCount];

        return match (true) {
            $last['backups'] != $next['backups'] => BanResult::DECIDED_BY_BACKUP,
            $last['points'] != $next['points'] => BanResult::DECIDED_BY_RANKING,
            default => BanResult::DECIDED_BY_RANDOM,
        };
    }

    /** @return array<string> */
    private function names(array $standings): array
    {
        return array_column($standings, 'faction');
    }

    private function publicTally(): array
    {
        return array_map(fn (array $s) => [
            'faction' => $s['faction'],
            'votes' => $s['votes'],
            'backups' => $s['backups'],
        ], $this->standings);
    }
}
