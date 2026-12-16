<?php

declare(strict_types=1);

namespace App\Draft;

use App\Draft\Commands\PlayerPick;
use App\Draft\Exceptions\InvalidPickException;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\AllianceTeamPosition;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class AllianceRulesTest extends TestCase
{
    /** @param array<string> $teams in the order of the draft */
    private function draft(array $teams, AllianceTeamPosition $position, bool $doublePicks = false): Draft
    {
        $names = array_map(fn (int $i) => 'Player ' . $i, array_keys($teams));
        $players = [];
        foreach ($teams as $i => $team) {
            $player = Player::create($names[$i])->putInTeam($team);
            $players[$player->id->value] = $player;
        }

        $draft = new Draft('alliance_test', false, $players, DraftSettingsFactory::make([
            'playerNames' => $names,
            'allianceMode' => true,
            'allianceTeamPosition' => $position,
            'allianceForceDoublePicks' => $doublePicks,
        ]), new Secrets('secret'), [], []);
        $draft->updateCurrentPlayer();

        return $draft;
    }

    private function pick(Draft $draft, PickCategory $category, string $option): void
    {
        $draft->updatePlayerData($draft->playerById($draft->currentPlayerId)->pick(new Pick($draft->currentPlayerId, $category, $option)));
        $draft->log[] = new Pick($draft->currentPlayerId, $category, $option);
        $draft->updateCurrentPlayer();
    }

    #[Test]
    public function neighborsDontTakeTheLastPairOfSeats(): void
    {
        $draft = $this->draft(['A', 'B', 'C', 'A', 'B', 'C'], AllianceTeamPosition::NEIGHBORS);
        $this->assertSame(['0', '1', '2', '3', '4', '5'], (new AllianceRules($draft))->positions());

        $this->pick($draft, PickCategory::POSITION, '0');
        $this->pick($draft, PickCategory::POSITION, '2');
        // the seat in between is the only one that nobody from C can use: their partner would have no seat next to it
        $this->assertSame(['3', '4', '5'], (new AllianceRules($draft))->positions());

        $this->pick($draft, PickCategory::POSITION, '3');
        // now C needs 3 and 4, so there's only one seat left for A
        $this->assertSame(['5'], (new AllianceRules($draft))->positions());
    }

    #[Test]
    public function stuckDraftsFromBeforeCanBeFinished(): void
    {
        $draft = $this->draft(['A', 'B', 'C', 'C', 'B', 'A'], AllianceTeamPosition::NEIGHBORS);
        foreach (['0', '2', '1'] as $position) {
            $this->pick($draft, PickCategory::POSITION, $position);
        }

        $this->assertSame(['3', '4', '5'], (new AllianceRules($draft))->positions());
    }

    /** @return iterable<string, array{int, AllianceTeamPosition, bool}> */
    public static function tables(): iterable
    {
        foreach ([4, 6, 8] as $players) {
            foreach (AllianceTeamPosition::cases() as $position) {
                foreach ([true, false] as $doublePicks) {
                    yield "$players players, {$position->value}" . ($doublePicks ? ', double picks' : '') => [$players, $position, $doublePicks];
                }
            }
        }
    }

    #[Test]
    #[DataProvider('tables')]
    public function everyDraftCanBeFinished(int $players, AllianceTeamPosition $position, bool $doublePicks): void
    {
        for ($i = 0; $i < 60; $i++) {
            $teams = array_map(fn (int $x) => 'ABCD'[intdiv($x, 2)], range(0, $players - 1));
            shuffle($teams);
            $draft = $this->draft($teams, $position, $doublePicks);

            while (! $draft->isDone) {
                $rules = new AllianceRules($draft);
                $categories = $rules->categories();
                $this->assertNotEmpty($categories);
                $category = $categories[array_rand($categories)];
                $positions = $rules->positions();
                $this->assertTrue($category != PickCategory::POSITION || $positions != []);
                $this->pick($draft, $category, $category == PickCategory::POSITION ? $positions[array_rand($positions)] : uniqid());
            }

            $seats = [];
            foreach ($draft->players as $player) {
                $seats[$player->team][] = (int) $player->pickedPosition;
            }
            foreach ($seats as [$a, $b]) {
                $distance = abs($a - $b);
                match ($position) {
                    AllianceTeamPosition::NEIGHBORS => $this->assertContains($distance, [1, $players - 1]),
                    AllianceTeamPosition::OPPOSITES => $this->assertSame(intdiv($players, 2), $distance),
                    AllianceTeamPosition::NONE => $this->assertNotSame(0, $distance),
                };
            }
        }
    }

    #[Test]
    public function partnersPickFromTheSameCategoryWithDoublePicks(): void
    {
        $draft = $this->draft(['A', 'B', 'B', 'A'], AllianceTeamPosition::NONE, true);
        $this->assertSame([PickCategory::FACTION, PickCategory::SLICE, PickCategory::POSITION], (new AllianceRules($draft))->categories());

        $this->pick($draft, PickCategory::FACTION, 'x');
        $this->pick($draft, PickCategory::POSITION, '2');
        $this->assertSame([PickCategory::POSITION], (new AllianceRules($draft))->categories());
        $this->pick($draft, PickCategory::POSITION, '1');

        $this->expectException(InvalidPickException::class);
        $this->expectExceptionMessage('same category');
        (new PlayerPick($draft, new Pick($draft->currentPlayerId, PickCategory::POSITION, '3')))->handle();
    }

    #[Test]
    public function aPositionThatSplitsATeamIsRefused(): void
    {
        $draft = $this->draft(['A', 'B', 'B', 'A'], AllianceTeamPosition::OPPOSITES);
        $this->pick($draft, PickCategory::POSITION, '0');
        $this->assertSame(['1', '3'], (new AllianceRules($draft))->positions());
        $this->assertSame(['1', '3'], $draft->toArray()['alliance_options']['positions']);

        $this->expectException(InvalidPickException::class);
        $this->expectExceptionMessage('sit together');
        (new PlayerPick($draft, new Pick($draft->currentPlayerId, PickCategory::POSITION, '2')))->handle();
    }
}