<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use App\Draft\Commands\GenerateDraft;
use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Commands\PlayerPick;
use App\Draft\Commands\UndoLastPick;
use App\Draft\Draft;
use App\Draft\Exceptions\InvalidPickException;
use App\Draft\Pick;
use App\Draft\PickCategory;
use App\Draft\PlayerId;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;

class KeleresTest extends TestCase
{
    private const MENTAK = 'The Mentak Coalition';
    private const XXCHA = 'The Xxcha Kingdom';
    private const ARGENT = 'The Argent Flight';

    private ?Draft $draft = null;

    #[After]
    public function deleteFiles(): void
    {
        foreach (glob('tmp/test-drafts/*' . ($this->draft?->id ?? '-') . '*') ?: [] as $file) {
            unlink($file);
        }
        @unlink('tmp/test-drafts/history.jsonl');
    }

    private function settings(array $factions, int $players, array $more = []): array
    {
        return [
            'playerNames' => array_slice(['Amy', 'Ben', 'Cat', 'Dan', 'Eve', 'Fay'], 0, $players),
            'numberOfSlices' => $players,
            'numberOfFactions' => count($factions),
            'customFactions' => $factions,
            'factionSets' => [Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS, Edition::THUNDERS_EDGE],
            'includeCouncilKeleresFaction' => true,
            'minimumTwoAlphaBetaWormholes' => false,
            'minimumLegendaryPlanets' => 0,
            ...$more,
        ];
    }

    /** @param array<string> $factions everything that's on offer, the players pick the first ones in this order */
    private function draftWith(array $factions, int $players, int $picks): Draft
    {
        $this->draft = (new GenerateDraft(DraftSettingsFactory::make($this->settings($factions, $players))))->handle();
        foreach (array_slice($factions, 0, $picks) as $faction) {
            $this->pick($faction);
        }

        return $this->draft;
    }

    private function pick(string $value, PickCategory $category = PickCategory::FACTION): void
    {
        (new PlayerPick($this->draft, new Pick(PlayerId::fromString($this->draft->currentPlayerId->value), $category, $value)))->handle();
    }

    private function choose(string $home, array $secrets): array
    {
        $_POST = ['id' => $this->draft->id, 'home' => $home, ...$secrets];

        try {
            $response = app()->handlerForRequest('/api/keleres')->handle();
        } finally {
            $_POST = [];
        }

        return [$response->code, json_decode($response->getBody(), true)];
    }

    #[Test]
    public function aHomeSystemIsChosenWhenEveryoneHasAFaction(): void
    {
        $draft = $this->draftWith([Keleres::NAME, self::MENTAK, 'The Winnu', self::XXCHA, 'The Nomad'], 3, 2);
        $admin = ['admin' => $draft->secrets->adminSecret];
        $this->assertArrayNotHasKey('keleres', $draft->toArray());
        $this->assertSame(400, $this->choose(self::XXCHA, $admin)[0]);

        $this->pick('The Winnu');
        $keleres = $draft->toArray()['keleres'];
        $this->assertNull($keleres['home']);
        $this->assertSame([self::XXCHA, self::ARGENT], array_column($keleres['options'], 'faction'));
        $this->assertSame(['faction' => self::XXCHA, 'tile' => '14', 'planets' => 'Archon Ren 2/3, Archon Tau 1/1'], $keleres['options'][0]);

        // only the player of the Keleres and admins
        $secrets = array_map(fn ($player) => $draft->secrets->generateSecretForPlayer($player->id), $draft->players);
        app()->repository->save($draft);
        foreach ($draft->players as $id => $player) {
            $this->assertSame($player->pickedFaction == Keleres::NAME ? 200 : 403, $this->choose(self::ARGENT, ['secret' => $secrets[$id]])[0]);
        }
        $this->assertSame(403, $this->choose(self::ARGENT, [])[0]);
        $this->assertSame(400, $this->choose(self::MENTAK, $admin)[0]);
        $this->assertSame(400, $this->choose('The Nomad', $admin)[0]);

        [$code, $json] = $this->choose(self::XXCHA, $admin);
        $this->assertSame(200, $code);
        $this->assertSame('14', $json['draft']['keleres']['home']['tile']);
        $this->assertSame(self::XXCHA, app()->repository->load($draft->id)->homeOfKeleres());
    }

    #[Test]
    public function theLastHomeSystemIsChosenAutomatically(): void
    {
        $draft = $this->draftWith([self::MENTAK, Keleres::NAME, self::XXCHA, self::ARGENT, 'The Nomad'], 3, 3);
        $this->assertSame(self::ARGENT, $draft->homeOfKeleres());
    }

    #[Test]
    public function undoingAFactionUndoesTheChoiceAsWell(): void
    {
        $draft = $this->draftWith([Keleres::NAME, 'The Winnu', 'The Nomad', self::ARGENT, self::XXCHA], 3, 3);
        $draft->keleresHome = self::ARGENT;
        $this->pick('0', PickCategory::SLICE);
        (new UndoLastPick($draft))->handle();
        $this->assertSame(self::ARGENT, $draft->homeOfKeleres());

        (new UndoLastPick($draft))->handle();
        $this->pick(self::XXCHA);
        $this->assertNull($draft->homeOfKeleres());
    }

    #[Test]
    public function oneFactionStaysFreeForTheKeleres(): void
    {
        $draft = $this->draftWith([Keleres::NAME, self::MENTAK, self::XXCHA, self::ARGENT, 'The Nomad', 'The Winnu'], 4, 3);
        $this->assertSame([self::ARGENT], $draft->toArray()['blocked_factions']);

        try {
            $this->pick(self::ARGENT);
            $this->fail('The last home system was picked');
        } catch (InvalidPickException $e) {
            $this->assertStringContainsString('has to stay free', $e->getMessage());
        }
        $this->pick('The Nomad');
        $this->assertSame(self::ARGENT, $draft->homeOfKeleres());
        $this->assertArrayNotHasKey('blocked_factions', $draft->toArray());
    }

    #[Test]
    public function theKeleresCantBePickedWithoutAHomeSystem(): void
    {
        $draft = $this->draftWith([self::MENTAK, self::XXCHA, self::ARGENT, Keleres::NAME, 'The Nomad'], 4, 3);
        $this->assertSame([Keleres::NAME], $draft->blockedFactions());
        $this->expectException(InvalidPickException::class);
        $this->pick(Keleres::NAME);
    }

    #[Test]
    public function thereIsAlwaysSomethingToPick(): void
    {
        $all = [Keleres::NAME, ...array_keys(Keleres::HEROES)];
        foreach ($all as $last) {
            $this->assertSame([], Keleres::blockedFactions($all, array_values(array_diff($all, [$last]))));
        }
    }

    #[Test]
    public function ifEveryFactionGetsPlayedOneOfTheHomesStaysOut(): void
    {
        $all = [Keleres::NAME, ...array_keys(Keleres::HEROES)];
        $pool = fn (int $factions, array $custom, int $seed) => array_map(fn (Faction $f) => $f->name, (new GenerateFactionPool(
            DraftSettingsFactory::make($this->settings($custom, 5, ['numberOfFactions' => $factions, 'seed' => $seed])),
        ))->handle());

        for ($seed = 1; $seed < 20; $seed++) {
            $exact = $pool(5, $all, $seed);
            $this->assertCount(5, array_unique($exact));
            $this->assertCount(3, array_intersect($exact, $all));
            $this->assertContains(Keleres::NAME, $exact);

            $this->assertCount(4, array_intersect($pool(6, $all, $seed), $all));
            $this->assertCount(3, array_intersect($pool(4, $all, $seed), $all));
        }
    }
}