<?php

declare(strict_types=1);

namespace App\Stats;

use App\Draft\PickCategory;

class Statistics
{
    public function __construct(
        /** @var array<DraftRecord> $records */
        private readonly array $records,
    ) {
    }

    public function numberOfDrafts(): int
    {
        return count($this->records);
    }

    /** Drafts that had at least one ban */
    public function numberOfDraftsWithBans(): int
    {
        return count(array_filter($this->records, fn (DraftRecord $r) => ! empty($r->banned)));
    }

    /**
     * Most popular factions first
     *
     * @return array<string, array{available: int, picked: int, order: ?float, first: int, banned: int}>
     */
    public function factions(): array
    {
        $factions = [];
        $orders = [];
        $empty = ['available' => 0, 'picked' => 0, 'order' => null, 'first' => 0, 'banned' => 0];

        foreach ($this->records as $record) {
            foreach ($record->factions as $name) {
                $factions[$name] ??= $empty;
                $factions[$name]['available']++;
            }
            foreach ($record->banned as $name) {
                $factions[$name] ??= $empty;
                $factions[$name]['banned']++;
            }
            foreach ($record->picked(PickCategory::FACTION) as $i => $name) {
                $factions[$name] ??= $empty;
                $factions[$name]['picked']++;
                $factions[$name]['first'] += $i == 0 ? 1 : 0;
                $orders[$name][] = $i + 1;
            }
        }

        foreach ($orders as $name => $order) {
            $factions[$name]['order'] = array_sum($order) / count($order);
        }

        $score = fn (array $f) => [$f['available'] > 0 ? $f['picked'] / $f['available'] : 0, -($f['order'] ?? 99)];
        ksort($factions);
        uasort($factions, fn (array $a, array $b) => $score($b) <=> $score($a));

        return $factions;
    }

    /**
     * Average slice that was picked 1st, 2nd, ... The key 0 contains the slices that nobody wanted.
     *
     * @return array<int, array{count: int, resources: float, influence: float, legendaries: float, specialties: float, wormholes: float}>
     */
    public function slices(): array
    {
        $groups = [];
        foreach ($this->records as $record) {
            $order = array_flip($record->picked(PickCategory::SLICE));
            foreach ($record->slices as $id => $slice) {
                $groups[isset($order[$id]) ? $order[$id] + 1 : 0][] = $slice;
            }
        }
        ksort($groups);
        // leftovers go last
        if (isset($groups[0])) {
            $leftovers = $groups[0];
            unset($groups[0]);
            $groups[0] = $leftovers;
        }

        $average = fn (array $slices, string $key) => array_sum(array_column($slices, $key)) / count($slices);

        return array_map(fn (array $slices) => [
            'count' => count($slices),
            'resources' => $average($slices, 'resources'),
            'influence' => $average($slices, 'influence'),
            'legendaries' => $average($slices, 'legendaries'),
            'specialties' => $average($slices, 'specialties'),
            'wormholes' => $average($slices, 'wormholes'),
        ], $groups);
    }

    /**
     * When each position was picked, on average. 0 is the speaker.
     *
     * @return array<int, float>
     */
    public function positions(): array
    {
        $orders = [];
        foreach ($this->records as $record) {
            foreach ($record->picked(PickCategory::POSITION) as $i => $position) {
                $orders[(int) $position][] = $i + 1;
            }
        }
        ksort($orders);

        return array_map(fn (array $order) => array_sum($order) / count($order), $orders);
    }

    /**
     * What players pick in the first round
     *
     * @return array<string, float> share of players by category
     */
    public function firstPicks(): array
    {
        $count = array_fill_keys(array_column(PickCategory::cases(), 'value'), 0);
        foreach ($this->records as $record) {
            $seen = [];
            foreach ($record->picks as $pick) {
                if (! isset($seen[$pick['player']])) {
                    $seen[$pick['player']] = true;
                    $count[$pick['category']]++;
                }
            }
        }

        $total = max(1, array_sum($count));
        arsort($count);

        return array_map(fn (int $c) => $c / $total, $count);
    }
}
