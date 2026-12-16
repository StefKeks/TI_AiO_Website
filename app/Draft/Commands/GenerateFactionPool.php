<?php

declare(strict_types=1);

namespace App\Draft\Commands;

use App\Draft\Settings;
use App\Shared\Command;
use App\TwilightImperium\Faction;
use App\TwilightImperium\Keleres;

/**
 * Generates a pool of draftable factions based on settings
 */
class GenerateFactionPool implements Command
{
    private readonly array $factionData;

    public function __construct(
        private readonly Settings $settings,
        /** @var array<string> $bannedFactions */
        private readonly array $bannedFactions = [],
        /** How many of the factions are going to be banned afterwards */
        private readonly int $bansToCome = 0,
    ) {
        $this->factionData = Faction::all();
    }

    /**
     * @return array<Faction>
     */
    public function handle(): array
    {
        $this->settings->seed->setForFactions();
        $factionsFromSets = $this->gatherFactionsFromSelectedSets();

        $gatheredFactions = [];
        // factions that weren't drawn, these can replace banned ones
        $reserve = [];

        $customFactions = $this->availableCustomFactions($factionsFromSets);

        if (! empty($customFactions)) {
            foreach ($customFactions as $f) {
                $gatheredFactions[] = $factionsFromSets[$f];
                // take out the selected faction, so it doesn't get re-drawn in the next part
                unset($factionsFromSets[$f]);
            }

            $factionsStillToGather = $this->settings->numberOfFactions - count($gatheredFactions);
            if ($factionsStillToGather > 0) {
                shuffle($factionsFromSets);
                $gatheredFactions = array_merge($gatheredFactions, array_slice($factionsFromSets, 0, $factionsStillToGather));
                $reserve = array_slice($factionsFromSets, $factionsStillToGather);
            }
        } else {
            $gatheredFactions = $factionsFromSets;
        }

        shuffle($gatheredFactions);

        $pool = array_slice($gatheredFactions, 0, $this->settings->numberOfFactions);
        $reserve = array_merge(array_slice($gatheredFactions, $this->settings->numberOfFactions), $reserve);

        return $this->replaceBannedFactions($pool, $reserve);
    }

    /**
     * Only the banned factions are replaced, so two drafts with the same seed
     * but different bans are still as similar as possible.
     *
     * @param array<Faction> $pool
     * @param array<Faction> $reserve
     * @return array<Faction>
     */
    private function replaceBannedFactions(array $pool, array $reserve): array
    {
        $isAllowed = fn (Faction $f) => ! in_array($f->name, $this->bannedFactions, true);
        $reserve = array_filter($reserve, $isAllowed);

        $factions = array_map(
            function (Faction $f) use ($isAllowed, &$reserve) {
                return $isAllowed($f) ? $f : array_shift($reserve);
            },
            $pool,
        );

        return $this->leaveHomeForKeleres(array_values(array_filter($factions)), $reserve);
    }

    /**
     * If every faction in the pool is going to be played, one that could lend the Council Keleres
     * its home system has to stay out.
     *
     * @param array<Faction> $pool
     * @param array<Faction> $reserve
     * @return array<Faction>
     */
    private function leaveHomeForKeleres(array $pool, array $reserve): array
    {
        $names = array_map(fn (Faction $f) => $f->name, $pool);

        $left = count($pool) - $this->bansToCome;
        if ($left > count($this->settings->playerNames) || ! in_array(Keleres::NAME, $names) || Keleres::homes($names) != []) {
            return $pool;
        }

        if ($reserve == []) {
            // only these factions were selected, but they can't be played together
            $reserve = array_filter(
                $this->gatherFactionsFromSelectedSets(),
                fn (Faction $f) => ! in_array($f->name, [...$names, ...$this->bannedFactions], true),
            );
            shuffle($reserve);
        }
        if ($reserve != []) {
            $homes = array_keys(array_intersect($names, array_keys(Keleres::HEROES)));
            $pool[end($homes)] = reset($reserve);
        }

        return $pool;
    }

    /**
     * All factions that could end up in the draft
     *
     * @return array<Faction>
     */
    public function candidates(): array
    {
        $factions = $this->gatherFactionsFromSelectedSets();

        // no random factions are added if there are enough custom ones
        $customFactions = $this->availableCustomFactions($factions);
        if (count($customFactions) >= $this->settings->numberOfFactions) {
            $factions = array_intersect_key($factions, array_flip($customFactions));
        }

        return array_values($factions);
    }

    /**
     * Custom factions can only be used if their set is selected
     *
     * @param array<string, Faction> $factionsFromSets
     * @return array<string>
     */
    private function availableCustomFactions(array $factionsFromSets): array
    {
        return array_filter($this->settings->customFactions, fn (string $name) => isset($factionsFromSets[$name]));
    }

    private function gatherFactionsFromSelectedSets(): array
    {
        return array_filter(
            $this->factionData,
            fn (Faction $faction) =>
                in_array($faction->edition, $this->settings->factionSets) ||
                $faction->name == 'The Council Keleres' && $this->settings->includeCouncilKeleresFaction,
        );
    }
}