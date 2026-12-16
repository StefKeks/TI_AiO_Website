<?php

declare(strict_types=1);

namespace App\TwilightImperium;

/**
 * What's on the faction sheets and the cards of the factions in short, for the rules overview.
 * The texts are in data/faction-sheets.json, technologies and breakthroughs are in Technologies:
 *
 * - unlock: the condition of a commander. All heroes need 3 scored objectives
 * - codex: the volume of the Codex that replaced the card, the new text is the one that's described
 * - only: there are two texts, for games with and without Thunder's Edge
 * - of: the side of The Firmament / The Obsidian this belongs to
 */
class FactionSheets
{
    public const LEADERS = ['agent' => 'Agent', 'commander' => 'Commander', 'hero' => 'Hero'];

    private static ?array $data = null;

    /** @return array<string, array> by name of the faction */
    public static function all(): array
    {
        return self::$data ??= json_decode(
            (string) file_get_contents(__DIR__ . '/../../data/faction-sheets.json'),
            true,
            flags: JSON_THROW_ON_ERROR,
        );
    }

    /**
     * What it starts with and what else belongs to it
     *
     * @return array<string, string> text by label
     */
    public static function facts(string $name): array
    {
        $components = new Components(true, true);
        [$units, $technologies] = $components->atTheStart($name);

        return array_filter([
            'Home system' => $name == Keleres::NAME
                ? 'the one of Mentak, Xxcha or Argent, whoever nobody plays'
                : implode(', ', array_map(
                    fn (Planet $p) => $p->name . ' ' . $p->resources . '/' . $p->influence,
                    $components->homePlanets($name),
                )),
            'Commodities' => (string) self::all()[$name]['commodities'],
            'Starting units' => $units['details'],
            $technologies['name'] => $technologies['details'],
        ]);
    }
}