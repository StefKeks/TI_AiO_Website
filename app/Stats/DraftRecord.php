<?php

declare(strict_types=1);

namespace App\Stats;

use App\Draft\Draft;
use App\Draft\Pick;
use App\Draft\PickCategory;
use App\Draft\Slice;
use App\TwilightImperium\Faction;

/**
 * What statistics need to know about a completed draft. Doesn't contain names or ids, so it can be kept forever.
 */
class DraftRecord
{
    public function __construct(
        /** @var array<string> $factions names of the factions that could be picked */
        public readonly array $factions,
        /** @var array<string> $banned */
        public readonly array $banned,
        /** @var array<array{resources: float, influence: float, legendaries: int, specialties: int, wormholes: int}> $slices */
        public readonly array $slices,
        /** @var array<array{player: int, category: string, value: string}> $picks in the order they were made */
        public readonly array $picks,
    ) {
    }

    public static function fromDraft(Draft $draft): self
    {
        $playerNumbers = array_flip(array_keys($draft->players));

        return new self(
            array_values(array_map(fn (Faction $f) => $f->name, $draft->factionPool)),
            $draft->bannedFactions,
            array_values(array_map(fn (Slice $s) => [
                'resources' => $s->optimalResources,
                'influence' => $s->optimalInfluence,
                'legendaries' => count($s->legendaryPlanets),
                'specialties' => count($s->specialties),
                'wormholes' => count($s->wormholes),
            ], $draft->slicePool)),
            array_map(fn (Pick $p) => [
                'player' => $playerNumbers[$p->playerId->value],
                'category' => $p->category->value,
                'value' => $p->pickedOption,
            ], $draft->log),
        );
    }

    /** @return array<string> what was picked in this category, in order */
    public function picked(PickCategory $category): array
    {
        return array_column(
            array_filter($this->picks, fn (array $p) => $p['category'] == $category->value),
            'value',
        );
    }

    public function toArray(): array
    {
        return [
            'factions' => $this->factions,
            'banned' => $this->banned,
            'slices' => $this->slices,
            'picks' => $this->picks,
        ];
    }

    public static function fromJson(array $data): self
    {
        return new self($data['factions'], $data['banned'], $data['slices'], $data['picks']);
    }
}
