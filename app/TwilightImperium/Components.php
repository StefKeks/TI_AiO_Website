<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use App\Draft\Settings;

/**
 * Everything a player needs from the boxes, to check whether it's all there.
 *
 * Names and extra components of the factions are in data/components.json, the numbers are from the setup
 * in the official rules (steps 3, 4 and 11 of the Living Rules Reference, page 6 of the Thunder's Edge rules).
 */
class Components
{
    private const UNITS = [
        // number in the base game and name, singular and plural
        'flagship' => [1, 'Flagship', 'Flagships'],
        'warsun' => [2, 'War sun', 'War suns'],
        'dreadnought' => [5, 'Dreadnought', 'Dreadnoughts'],
        'carrier' => [4, 'Carrier', 'Carriers'],
        'cruiser' => [8, 'Cruiser', 'Cruisers'],
        'destroyer' => [8, 'Destroyer', 'Destroyers'],
        'fighter' => [10, 'Fighter', 'Fighters'],
        'infantry' => [12, 'Infantry', 'Infantry'],
        'mech' => [4, 'Mech', 'Mechs'],
        'pds' => [6, 'PDS', 'PDS'],
        'spacedock' => [3, 'Space dock', 'Space docks'],
    ];

    private const TECHNOLOGIES = [
        'Blue technologies' => [['Antimass Deflectors', 'Gravity Drive', 'Fleet Logistics', 'Light/Wave Deflector'], ['Dark Energy Tap', 'Sling Relay']],
        'Green technologies' => [['Neural Motivator', 'Dacxive Animators', 'Hyper Metabolism', 'X-89 Bacterial Weapon'], ['Psychoarchaeology', 'Bio-Stims']],
        'Yellow technologies' => [['Sarween Tools', 'Graviton Laser System', 'Transit Diodes', 'Integrated Economy'], ['Scanlink Drone Network', 'Predictive Intelligence']],
        'Red technologies' => [['Plasma Scoring', 'Magen Defense Grid', 'Duranium Armor', 'Assault Cannon'], ['AI Development Algorithm', 'Self-Assembly Routines']],
        'Unit upgrades' => [['War Sun', 'Dreadnought II', 'Carrier II', 'Cruiser II', 'Destroyer II', 'Fighter II', 'Infantry II', 'PDS II', 'Space Dock II'], []],
    ];

    /** @var array<string, array> by faction name */
    private static ?array $factions = null;

    public function __construct(
        public readonly bool $prophecyOfKings,
        public readonly bool $thundersEdge,
    ) {
    }

    /**
     * @param array<string> $factions names of the factions in the game
     */
    public static function forGame(Settings $settings, array $factions): self
    {
        $isUsed = fn (Edition $edition) => $settings->includesFactionSet($edition)
            || $settings->includesTileSet($edition)
            || array_any($factions, fn (string $name) => (Faction::all()[$name] ?? null)?->edition === $edition);

        return new self(
            // the Council Keleres need Prophecy of Kings as well
            $isUsed(Edition::PROPHECY_OF_KINGS) || in_array(Keleres::NAME, $factions),
            $settings->includesFactionSet(Edition::THUNDERS_EDGE) || $settings->includesTileSet(Edition::THUNDERS_EDGE),
        );
    }

    /** @return array<string> */
    public function colors(): array
    {
        $colors = ['Black', 'Blue', 'Green', 'Purple', 'Red', 'Yellow'];

        return $this->prophecyOfKings ? [...$colors, 'Orange', 'Pink'] : $colors;
    }

    /**
     * Components with the symbol of the faction
     *
     * @param ?string $keleresHome the faction whose home system the Council Keleres use, if they have already chosen
     * @return array<array{count: ?int, name: string, details: string}>
     */
    public function ofFaction(string $name, ?string $keleresHome = null): array
    {
        $data = $this->factionData($name);
        $isKeleres = $name == Keleres::NAME;
        if ($isKeleres && $keleresHome != null) {
            $data['tiles'] = [Keleres::describeHome($keleresHome)['tile']];
            $data['leaders']['hero'] = [Keleres::HEROES[$keleresHome]];
        }
        $homeIsOpen = $isKeleres && $keleresHome == null;
        $tokens = $homeIsOpen ? 'of the same faction as the home system' : ($isKeleres ? $keleresHome : '');
        // they become the Obsidian when all of their plots are revealed
        $isFirmament = $name == 'The Firmament / The Obsidian';
        $tiles = array_values(array_unique(array_map('intval', $data['tiles'] ?? [])));
        $planets = array_merge(...array_map(
            fn (string $id) => array_map(fn (SpaceObject $p) => $p->name, [...Tile::all()[$id]->planets, ...Tile::all()[$id]->spaceStations]),
            $data['tiles'] ?? [],
        ));

        $items = [
            self::item($isFirmament ? 2 : 1, $isFirmament ? 'Faction sheets' : 'Faction sheet', $isFirmament ? $name : ''),
            self::item(max(1, count($tiles)), count($tiles) > 1 ? 'Home system tiles' : 'Home system tile', $homeIsOpen ? 'of the Mentak, the Xxcha or the Argent Flight: one that nobody plays' : implode(', ', $tiles) . ($isKeleres ? ', ' . $keleresHome : '')),
            self::item($homeIsOpen ? null : count($planets), count($planets) == 1 ? 'Planet card' : 'Planet cards', $homeIsOpen ? 'of that home system' : implode(', ', $planets)),
            self::item(16, 'Command tokens', $tokens),
            self::item(17, 'Control tokens', $tokens),
        ];

        if ($data == []) {
            return $items;
        }

        $notes = $data['promissory_notes'];
        $items[] = self::item(count($data['technologies']), 'Faction technologies', implode(', ', $data['technologies']));
        $items[] = self::item(count($notes), count($notes) == 1 ? 'Promissory note' : 'Promissory notes', implode(', ', $notes));
        if ($this->prophecyOfKings) {
            foreach (['agent' => 'Agent', 'commander' => 'Commander', 'hero' => 'Hero'] as $type => $label) {
                $leaders = $data['leaders'][$type];
                $items[] = self::item(count($leaders), count($leaders) == 1 ? $label : ($type == 'hero' ? 'Heroes' : $label . 's'), implode(' / ', $leaders));
            }
            $items[] = self::item(1, 'Mech card', $data['mech']);
        }
        if ($this->thundersEdge) {
            $items[] = self::item(1, 'Breakthrough', $data['breakthrough']);
        }
        foreach ($data['extra'] as $extra) {
            if ($this->includes(Edition::from($extra['set']))) {
                $items[] = self::item($extra['count'], $extra['name'], $extra['details']);
            }
        }

        return array_values(array_filter($items, fn (array $item) => $item['count'] !== 0));
    }

    /**
     * Components in the color of the player
     *
     * @return array<array{count: ?int, name: string, details: string}>
     */
    public function ofColor(): array
    {
        $items = [self::item(1, 'Command sheet')];
        if ($this->prophecyOfKings) {
            $items[] = self::item(1, 'Leader sheet');
        }

        $notes = ['Ceasefire', 'Trade Agreement', 'Political Secret', 'Support for the Throne', ...($this->prophecyOfKings ? ['Alliance'] : [])];
        $items[] = self::item(count($notes), 'Promissory notes', implode(', ', $notes));

        foreach (self::TECHNOLOGIES as $type => [$base, $expansion]) {
            $names = $this->prophecyOfKings ? [...$base, ...$expansion] : $base;
            $items[] = self::item(count($names), $type, implode(', ', $names));
        }

        return $items;
    }

    /**
     * Plastic units in the color of the player
     *
     * @return array<array{count: ?int, name: string, details: string}>
     */
    public function units(): array
    {
        $units = $this->prophecyOfKings ? self::UNITS : array_diff_key(self::UNITS, ['mech' => true]);

        return array_values(array_map(fn (array $unit) => self::item($unit[0], $unit[0] == 1 ? $unit[1] : $unit[2]), $units));
    }

    /**
     * What goes onto the board and the sheets before the game starts
     *
     * @return array<array{count: ?int, name: string, details: string}>
     */
    public function atTheStart(string $name): array
    {
        $start = $this->factionData($name)['start'] ?? null;
        if ($start == null) {
            return [];
        }

        $units = [];
        foreach (self::UNITS as $type => [, $singular, $plural]) {
            $number = $start['units'][$type] ?? 0;
            if ($number > 0) {
                $units[] = $number . ' ' . ($type == 'pds' ? $singular : strtolower($number == 1 ? $singular : $plural));
            }
        }

        $technologies = $start['technologies'];

        return [
            self::item(array_sum($start['units']), 'Units in your home system', implode(', ', $units)),
            $technologies == []
                ? self::item(null, 'Starting technologies', $start['choose'] ?? 'none')
                : self::item(count($technologies), count($technologies) == 1 ? 'Starting technology' : 'Starting technologies', implode(', ', $technologies)),
            self::item(8, 'Command tokens on your command sheet', '3 tactic, 3 fleet, 2 strategy'),
            self::item(1, 'Control token on the victory point track', 'on 0'),
            self::item(2, 'Secret objectives', 'draw two and keep one'),
        ];
    }

    /** @return array<Planet> */
    public function homePlanets(string $name): array
    {
        return array_merge(...array_map(fn (string $id) => Tile::all()[$id]->planets, $this->factionData($name)['tiles'] ?? []));
    }

    /** @return array<array{name: string, details: string, count: int, set: string}> what only this faction has, besides the usual cards */
    public function extras(string $name): array
    {
        return $this->factionData($name)['extra'] ?? [];
    }

    private function includes(Edition $edition): bool
    {
        return match ($edition) {
            Edition::PROPHECY_OF_KINGS => $this->prophecyOfKings,
            Edition::THUNDERS_EDGE => $this->thundersEdge,
            default => true,
        };
    }

    private function factionData(string $name): array
    {
        self::$factions ??= json_decode(file_get_contents('data/components.json'), true);
        $data = self::$factions[$name] ?? [];

        return $this->thundersEdge ? $data : array_replace_recursive($data, $data['without_te'] ?? []);
    }

    /** @return array{count: ?int, name: string, details: string} */
    private static function item(?int $count, string $name, string $details = ''): array
    {
        return ['count' => $count, 'name' => $name, 'details' => $details];
    }
}
