<?php

declare(strict_types=1);

namespace App\TwilightImperium;

/**
 * The Council Keleres don't have a home system. Their player chooses one of three factions that nobody plays,
 * and takes the home system and the tokens of that faction, and the hero that belongs to it.
 */
class Keleres
{
    public const NAME = 'The Council Keleres';

    /** Hero by faction */
    public const HEROES = [
        'The Mentak Coalition' => 'Harka Leeds',
        'The Xxcha Kingdom' => 'Odlynn Myrr',
        'The Argent Flight' => 'Kuuasi Aun Jalatai',
    ];

    /**
     * @param array<string> $playedFactions
     * @return array<string> factions that can lend their home system
     */
    public static function homes(array $playedFactions): array
    {
        return array_values(array_diff(array_keys(self::HEROES), $playedFactions));
    }

    /**
     * The Keleres can't be played without a home system, so one of the factions has to stay free for them.
     *
     * @param array<string> $factionPool
     * @param array<string> $playedFactions
     * @return array<string> factions that nobody can choose at the moment
     */
    public static function blockedFactions(array $factionPool, array $playedFactions): array
    {
        $homes = self::homes($playedFactions);
        $blocked = match (true) {
            in_array(self::NAME, $playedFactions) => count($homes) == 1 ? $homes : [],
            default => $homes == [] ? [self::NAME] : [],
        };

        $available = array_diff($factionPool, $playedFactions);

        // whoever is next always has something to choose from
        return array_diff($available, $blocked) == [] ? [] : array_values(array_intersect($blocked, $available));
    }

    /** @return array{faction: string, tile: string, planets: string} */
    public static function describeHome(string $faction): array
    {
        $tile = Faction::all()[$faction]->homeSystemTileNumber;

        return [
            'faction' => $faction,
            'tile' => $tile,
            'planets' => implode(', ', array_map(
                fn (Planet $p) => $p->name . ' ' . $p->resources . '/' . $p->influence,
                Tile::all()[$tile]->planets,
            )),
        ];
    }
}