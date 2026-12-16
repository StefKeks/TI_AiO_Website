<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use App\Draft\Commands\GenerateDraft;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class ComponentsTest extends TestCase
{
    use CompletesDrafts;

    private function total(array $items): int
    {
        return array_sum(array_column($items, 'count'));
    }

    private function numberOf(array $items, string $name): int
    {
        return $this->total(array_filter($items, fn (array $item) => str_contains($item['name'], $name)));
    }

    #[Test]
    public function theNumbersAreTheOnesFromTheRules(): void
    {
        $base = new Components(false, false);
        $this->assertSame(59, $this->total($base->units()));
        $this->assertSame(25, $this->numberOf($base->ofColor(), 'technologies') + $this->numberOf($base->ofColor(), 'Unit upgrades'));
        $this->assertSame(4, $this->numberOf($base->ofColor(), 'Promissory notes'));
        $this->assertSame(0, $this->numberOf($base->ofColor(), 'Leader sheet'));
        $this->assertCount(6, $base->colors());

        $expansion = new Components(true, false);
        $this->assertSame(63, $this->total($expansion->units()));
        $this->assertSame(33, $this->numberOf($expansion->ofColor(), 'technologies') + $this->numberOf($expansion->ofColor(), 'Unit upgrades'));
        $this->assertSame(5, $this->numberOf($expansion->ofColor(), 'Promissory notes'));
        $this->assertSame(1, $this->numberOf($expansion->ofColor(), 'Leader sheet'));
        $this->assertCount(8, $expansion->colors());
    }

    public static function factions(): iterable
    {
        foreach (Faction::all() as $name => $faction) {
            if (! in_array($faction->edition, [Edition::DISCORDANT_STARS, Edition::DISCORDANT_STARS_PLUS])) {
                yield $name => [$name];
            }
        }
    }

    #[Test]
    #[DataProvider('factions')]
    public function everyFactionIsComplete(string $name): void
    {
        $components = new Components(true, true);
        $items = $components->ofFaction($name);
        $isFirmament = $name == 'The Firmament / The Obsidian';

        $this->assertSame(16, $this->numberOf($items, 'Command tokens'));
        $this->assertSame(17, $this->numberOf($items, 'Control tokens'));
        $this->assertSame(2, $this->numberOf($items, 'Faction technologies'));
        $this->assertSame(1, $this->numberOf($items, 'Mech card'));
        $this->assertSame(1, $this->numberOf($items, 'Breakthrough'));
        $this->assertGreaterThanOrEqual(1, $this->numberOf($items, 'Promissory note'));
        foreach (['Agent', 'Commander', 'Hero'] as $leader) {
            $this->assertGreaterThanOrEqual(1, $this->numberOf($items, $leader), $leader);
        }
        $this->assertSame($isFirmament ? 2 : 1, $this->numberOf($items, 'Faction sheet'));
        foreach ($items as $item) {
            if (! str_ends_with($item['name'], 'tokens') && ! in_array($item['name'], ['Faction sheet', 'Naalu "0" token', 'Sever token', 'Helios cards', 'Ocean cards', 'Plot cards'])) {
                $this->assertNotSame('', $item['details'], $item['name']);
            }
        }
        // ticks are saved by name and details
        $ids = array_map(fn (array $item) => $item['name'] . $item['details'], $items);
        $this->assertSame($ids, array_unique($ids));

        $available = [];
        foreach ($components->units() as $unit) {
            $available[strtolower($unit['name'])] = $unit['count'];
        }
        [$start, $technologies] = $components->atTheStart($name);
        $this->assertGreaterThan(5, $start['count']);
        $this->assertSame($start['count'], array_sum(array_map('intval', explode(', ', $start['details']))));
        foreach (explode(', ', $start['details']) as $unit) {
            [$number, $type] = explode(' ', strtolower($unit), 2);
            $this->assertLessThanOrEqual($available[$type] ?? $available[$type . 's'], (int) $number);
        }
        // starting technologies are in the player's color, only the Nekro start with some of their own
        $this->assertNotSame('', $technologies['details']);
        if ($technologies['count'] !== null) {
            $cards = implode(', ', array_column([...$components->ofColor(), ...$components->ofFaction($name)], 'details'));
            foreach (explode(', ', $technologies['details']) as $technology) {
                $this->assertStringContainsString($technology, $cards);
            }
        }
    }

    #[Test]
    public function componentsOfExpansionsAreOnlyThereIfTheExpansionIs(): void
    {
        $names = fn (Components $components, string $faction) => implode('|', array_map(
            fn (array $item) => $item['count'] . ' ' . $item['name'] . ' ' . $item['details'],
            $components->ofFaction($faction),
        ));

        $this->assertStringNotContainsString('tear', $names(new Components(false, false), 'The Nekro Virus'));
        $this->assertStringNotContainsString('Agent', $names(new Components(false, false), 'The Nekro Virus'));
        $this->assertStringContainsString('2 Assimilator tokens X and Y', $names(new Components(false, false), 'The Nekro Virus'));
        $this->assertStringContainsString('3 Dimensional tear tokens', $names(new Components(true, false), 'The Nekro Virus'));
        $this->assertStringNotContainsString('Helios', $names(new Components(true, false), 'The Nekro Virus'));
        $this->assertStringContainsString('7 Assimilator tokens Z', $names(new Components(true, true), 'The Nekro Virus'));

        // these were replaced in Thunder's Edge
        $this->assertStringContainsString('Ta Zern', $names(new Components(true, false), 'The Universities of Jol-Nar'));
        $this->assertStringContainsString('Agnlan Oln', $names(new Components(true, true), 'The Universities of Jol-Nar'));
        $this->assertStringContainsString('2 Faction technologies I.I.H.Q. Modernization, Agency', $names(new Components(true, false), 'The Council Keleres'));
        $this->assertStringContainsString('2 Faction technologies Executive Order, Agency', $names(new Components(true, true), 'The Council Keleres'));
        $this->assertStringContainsString('2 Home system tiles 17, 51|1 Planet card Creuss|', $names(new Components(true, true), 'The Ghosts of Creuss'));
        $this->assertStringContainsString('1 Home system tile 96|4 Planet cards Cronos, Tallin, Cronos Hollow, Tallin Hollow|', $names(new Components(true, true), 'The Firmament / The Obsidian'));
    }

    #[Test]
    public function theKeleresUseTheHomeSystemTheyHaveChosen(): void
    {
        $components = new Components(true, true);
        $items = array_column($components->ofFaction(Keleres::NAME), null, 'name');
        $this->assertStringContainsString('nobody plays', $items['Home system tile']['details']);
        $this->assertNull($items['Planet card']['count'] ?? $items['Planet cards']['count']);
        $this->assertSame(3, $items['Heroes']['count']);

        $items = array_column($components->ofFaction(Keleres::NAME, 'The Xxcha Kingdom'), null, 'name');
        $this->assertSame('14, The Xxcha Kingdom', $items['Home system tile']['details']);
        $this->assertSame(2, $items['Planet cards']['count']);
        $this->assertSame('The Xxcha Kingdom', $items['Control tokens']['details']);
        $this->assertSame('Odlynn Myrr', $items['Hero']['details']);
    }

    #[Test]
    public function thePageShowsEveryoneAsSoonAsTheDraftIsDone(): void
    {
        $draft = (new GenerateDraft(DraftSettingsFactory::make([
            'playerNames' => ['Amy', '<b>Ben</b>', 'Cat'],
            'numberOfSlices' => 5,
            'numberOfFactions' => 6,
            'minimumTwoAlphaBetaWormholes' => false,
            'minimumLegendaryPlanets' => 0,
        ])))->handle();
        $page = fn () => app()->handlerForRequest('/d/' . $draft->id . '/components')->handle();

        try {
            app()->repository->save($draft);
            $this->assertStringContainsString('as soon as the', $page()->getBody());
            $this->assertStringNotContainsString('<summary>', $page()->getBody());

            $this->completeDraft($draft);
            app()->repository->save($draft);
            $body = $page()->getBody();
            $this->assertSame(3, substr_count($body, '<summary>'));
            $this->assertStringNotContainsString('<b>Ben', $body);
            foreach ($draft->players as $player) {
                $this->assertStringContainsString(htmlspecialchars((string) $player->pickedFaction), $body);
            }
        } finally {
            @unlink('tmp/test-drafts/draft_' . $draft->id . '.json');
            @unlink('tmp/test-drafts/history.jsonl');
        }

        $this->assertSame(404, $page()->code);
    }
}