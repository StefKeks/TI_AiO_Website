<?php

declare(strict_types=1);

namespace App\Event;

use Random\Randomizer;

/**
 * Counts ranked ballots. The first {banCount} factions on a ballot are ban votes, the rest are backups.
 *
 * Factions are ordered by ban votes. Ties are settled by backup votes, then by how high the
 * faction was ranked across all ballots, and if all else fails by a random draw.
 *
 * If votes are weighted, every faction on a ballot gets points: 3 for the last one, and 2 more for each place
 * above that. They are counted as votes. Ties are settled by how many players named the faction (counted as
 * backups), and then by how many of them put it first.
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
        bool $weighted = false,
    ) {
        $standings = [];

        foreach ($ballots as $ballot) {
            foreach (array_values($ballot) as $i => $faction) {
                $standings[$faction] ??= ['faction' => $faction, 'votes' => 0, 'backups' => 0, 'points' => 0];
                if ($weighted) {
                    $standings[$faction]['votes'] += 2 * (count($ballot) - $i) + 1;
                    $standings[$faction]['backups']++;
                    $standings[$faction]['points'] += $i == 0 ? 1 : 0;

                    continue;
                }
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
     * @param bool $backupsFirst only divide factions that have the same number of backup votes as well
     * @return array<int, BanResult> one for each table, starting at 0
     */
    public function splitResults(int $numberOfTables, bool $backupsFirst = false): array
    {
        $score = fn (array $s) => $backupsFirst ? [$s['votes'], $s['backups']] : [$s['votes']];
        $tied = $this->names($this->tied($score));

        if (empty($tied)) {
            return array_fill(0, $numberOfTables, $this->result());
        }

        $cutoff = $score($this->standings[$this->banCount]);
        $bannedEverywhere = $this->names(array_filter($this->standings, fn (array $s) => $score($s) > $cutoff));
        $openSpots = $this->banCount - count($bannedEverywhere);

        $results = [];
        for ($table = 0; $table < $numberOfTables; $table++) {
            $banned = $bannedEverywhere;
            for ($i = 0; $i < $openSpots; $i++) {
                $banned[] = $tied[($table * $openSpots + $i) % count($tied)];
            }
            $results[] = new BanResult(
                $banned,
                $this->publicTally(),
                $this->names($this->tied()),
                $backupsFirst ? BanResult::DECIDED_BY_BACKUP_AND_SPLIT : BanResult::DECIDED_BY_SPLIT,
            );
        }

        return $results;
    }

    /** @return array<int> */
    private function rank(array $standing): array
    {
        return [$standing['votes'], $standing['backups'], $standing['points']];
    }

    /**
     * Factions with the same score, where only some of them can be banned
     *
     * @param ?callable(array): array<int> $score only looks at ban votes by default
     */
    private function tied(?callable $score = null): array
    {
        $score ??= fn (array $s) => [$s['votes']];

        if (! isset($this->standings[$this->banCount])) {
            return [];
        }

        $cutoff = $score($this->standings[$this->banCount]);
        if ($score($this->standings[$this->banCount - 1]) != $cutoff) {
            return [];
        }

        return array_values(array_filter($this->standings, fn (array $s) => $score($s) == $cutoff));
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
