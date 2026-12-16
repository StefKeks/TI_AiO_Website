<?php

declare(strict_types=1);

namespace App\TwilightImperium;

/**
 * All technologies and breakthroughs in short, for the rules overview. They're in data/technologies.json:
 *
 * - needs: one letter (B, G, Y or R) for each prerequisite
 * - codex: the card was replaced by a newer version, which is the one that's described
 * - only: the faction has this card only with or without Thunder's Edge
 */
class Technologies
{
    public const COLORS = [
        'blue' => 'Propulsion',
        'green' => 'Biotic',
        'yellow' => 'Cybernetic',
        'red' => 'Warfare',
        'unit' => 'Unit upgrades',
    ];

    public const PREREQUISITES = ['B' => 'blue', 'G' => 'green', 'Y' => 'yellow', 'R' => 'red'];

    private static ?array $data = null;

    /** @return array<string, array<array>> by color, the ones with the fewest prerequisites first */
    public static function general(): array
    {
        return array_map(
            fn (string $color) => array_values(array_filter(self::data()['general'], fn (array $t) => $t['color'] == $color)),
            array_combine(array_keys(self::COLORS), array_keys(self::COLORS)),
        );
    }

    /** @return array<string, array{technologies: array<array>, breakthrough: array}> by name of the faction */
    public static function ofFactions(): array
    {
        return self::data()['factions'];
    }

    private static function data(): array
    {
        return self::$data ??= json_decode(
            (string) file_get_contents(__DIR__ . '/../../data/technologies.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }
}