<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\Test;

class TechnologiesTest extends TestCase
{
    /** @return array<string, array> */
    private function components(): array
    {
        return json_decode(file_get_contents(__DIR__ . '/../../data/components.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    #[Test]
    public function everyFactionHasTheSameTechnologiesAsInTheChecklist(): void
    {
        $factions = Technologies::ofFactions();
        $this->assertEqualsCanonicalizing(array_keys($this->components()), array_keys($factions));

        foreach ($this->components() as $name => $data) {
            $names = fn (string $hidden) => array_column(
                array_filter($factions[$name]['technologies'], fn (array $t) => ($t['only'] ?? '') != $hidden),
                'name',
            );

            $this->assertEqualsCanonicalizing($data['technologies'], $names('without TE'), $name);
            $this->assertEqualsCanonicalizing($data['without_te']['technologies'] ?? $data['technologies'], $names('TE'), $name);
            $this->assertSame($data['breakthrough'], $factions[$name]['breakthrough']['name']);
            $this->assertCount($name == 'The Nekro Virus' ? 0 : 2, $factions[$name]['breakthrough']['synergy'], $name);
        }
    }

    #[Test]
    public function everyTechnologyIsComplete(): void
    {
        $general = Technologies::general();
        $this->assertSame([6, 6, 6, 6, 9], array_values(array_map(count(...), $general)));

        $all = [...array_merge(...array_values($general)), ...array_merge(...array_column(Technologies::ofFactions(), 'technologies'))];
        foreach ($all as $technology) {
            $this->assertMatchesRegularExpression('/^B*G*Y*R*$/', $technology['needs'], $technology['name']);
            $this->assertNotSame('', ($technology['stats'] ?? '') . implode('', $technology['text']), $technology['name']);
        }
    }
}