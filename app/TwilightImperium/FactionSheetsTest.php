<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\Test;

class FactionSheetsTest extends TestCase
{
    /** @return array<string, array> */
    private function components(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../../data/components.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function everyFactionHasTheSameCardsAsInTheChecklist(): void
    {
        $sheets = FactionSheets::all();
        $this->assertSame(array_keys($this->components()), array_keys($sheets));

        foreach ($this->components() as $name => $data) {
            $sheet = $sheets[$name];
            $names = fn (array $cards) => array_values(array_unique(array_column($cards, 'name')));

            $this->assertEqualsCanonicalizing($data['promissory_notes'], $names($sheet['promissory_notes']), $name);
            foreach (array_keys(FactionSheets::LEADERS) as $type) {
                $leaders = array_filter($sheet['leaders'], fn (array $leader) => $leader['type'] == $type);
                $this->assertEqualsCanonicalizing($data['leaders'][$type], $names($leaders), $name);
            }
            $this->assertSame($data['mech'], implode(' / ', $names($sheet['mech'])));
            $this->assertNotEmpty($sheet['flagship'], $name);
        }
    }

    #[Test]
    public function everyCardIsComplete(): void
    {
        foreach (FactionSheets::all() as $name => $sheet) {
            $this->assertContains($sheet['commodities'], range(1, 6), $name);
            $this->assertNotEmpty($sheet['abilities'], $name);

            $cards = [...$sheet['abilities'], ...$sheet['leaders'], ...$sheet['mech'], ...$sheet['flagship'], ...$sheet['units'], ...$sheet['promissory_notes']];
            foreach ($cards as $card) {
                $this->assertNotSame('', ($card['stats'] ?? '') . implode('', $card['text']), $name . ': ' . $card['name']);
                $this->assertSame(($card['type'] ?? '') == 'commander', isset($card['unlock']), $card['name']);
            }

            // cards with a new text come in pairs, so that there's one for every box
            foreach (array_count_values(array_column(array_filter($cards, fn (array $c) => isset($c['only'])), 'name')) as $card => $number) {
                $this->assertSame(2, $number, (string) $card);
            }
        }
    }

    #[Test]
    public function factsTellWhatAFactionStartsWith(): void
    {
        $this->assertSame([
            'Home system' => 'Nestphar 3/2',
            'Commodities' => '3',
            'Starting units' => '1 carrier, 1 cruiser, 2 fighters, 4 infantry, 1 PDS, 1 space dock',
            'Starting technology' => 'Magen Defense Grid',
        ], FactionSheets::facts('The Arborec'));

        foreach (array_keys(FactionSheets::all()) as $name) {
            $this->assertCount(4, FactionSheets::facts($name), $name);
        }
        $this->assertStringContainsString('whoever nobody plays', FactionSheets::facts(Keleres::NAME)['Home system']);
    }
}