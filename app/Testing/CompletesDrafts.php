<?php

declare(strict_types=1);

namespace App\Testing;

use App\Draft\Commands\PlayerPick;
use App\Draft\Draft;
use App\Draft\Pick;
use App\Draft\PickCategory;

trait CompletesDrafts
{
    /** Everyone picks the first faction, slice or position that's left, in that order */
    private function completeDraft(Draft $draft): Draft
    {
        $available = [
            'faction' => array_map(fn ($f) => $f->name, array_values($draft->factionPool)),
            'slice' => array_map('strval', array_keys($draft->slicePool)),
            'position' => array_map('strval', range(0, count($draft->players) - 1)),
        ];

        while (! $draft->isDone) {
            $player = $draft->playerById($draft->currentPlayerId);
            $category = array_find(PickCategory::cases(), fn (PickCategory $c) => $player->getPick($c) === null);
            $value = array_shift($available[$category->value]);
            (new PlayerPick($draft, new Pick($player->id, $category, $value)))->handle();
        }

        return $draft;
    }
}
