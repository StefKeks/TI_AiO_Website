<?php

declare(strict_types=1);

namespace App\Game;

use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;

class GameTest extends TestCase
{
    private const NOW = 1_000_000;
    private const STAGE_1 = ['erect_a_monument', 'sway_the_council', 'raise_a_fleet', 'make_history', 'expand_borders', 'corner_the_market'];
    private const STAGE_2 = ['found_a_golden_age', 'subdue_the_galaxy', 'conquer_the_weak', 'command_an_armada', 'protect_the_border'];

    private int $now = self::NOW;

    private function game(int $players, array $options = [], array $factions = []): Game
    {
        $gamePlayers = [];
        foreach (array_slice(['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h'], 0, $players) as $i => $id) {
            // in an alliance game a and b are a team, c and d, ...
            $gamePlayers[$id] = new GamePlayer($id, strtoupper($id), $factions[$id] ?? 'The Winnu', chr(ord('A') + intdiv($i, 2)));
        }
        $options = ['target' => 10, 'alliance' => false, 'clock' => true, 'galactic_events' => [], ...$options];

        return new Game('test', $gamePlayers, GameOptions::fromJson($options), self::NOW);
    }

    private function do(Game $game, string $type, array $parameters = [], bool $confirmed = false): void
    {
        $game->act(['type' => $type, ...$parameters], 'Someone', $this->now, $confirmed);
    }

    private function assertRefused(string $exception, string $message, callable $action): void
    {
        try {
            $action();
        } catch (GameException $e) {
            $this->assertSame($exception, $e::class, $e->getMessage());
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }
        $this->fail('Should have been refused: ' . $message);
    }

    private function nextPhase(Game $game, bool $confirmed = false): void
    {
        $state = $game->state();
        $this->do($game, 'next_phase', ['phase' => $state->phase->value, 'round' => $state->round], $confirmed);
    }

    /** @param array<int> $cards in the order they're chosen */
    private function chooseCards(Game $game, array $cards): void
    {
        foreach ($cards as $card) {
            $this->do($game, 'pick_card', ['player' => $game->state()->nextToPick(), 'card' => $card]);
        }
        $this->nextPhase($game);
    }

    private function everyonePasses(Game $game): void
    {
        while (($player = $game->state()->current) != null) {
            $this->do($game, 'pass', ['player' => $player], true);
        }
    }

    /** Everything up to the status phase of this round */
    private function playRound(Game $game, array $cards): void
    {
        $this->chooseCards($game, $cards);
        $this->everyonePasses($game);
    }

    private function points(Game $game, string $player, int $amount): void
    {
        $this->do($game, 'points', ['player' => $player, 'amount' => $amount]);
    }

    private function score(Game $game, string $player, string $objective, bool $confirmed = false): void
    {
        $this->do($game, 'score', ['player' => $player, 'objective' => $objective], $confirmed);
    }

    private function reveal(Game $game, string $objective, bool $confirmed = false): void
    {
        $this->do($game, 'reveal', ['objective' => $objective], $confirmed);
    }

    #[Test]
    public function theObjectivesAreComplete(): void
    {
        $count = fn (?int $stage) => count(array_filter(Objective::all(), fn (Objective $o) => $o->stage === $stage));

        $this->assertSame([20, 20, 40], [$count(1), $count(2), $count(null)]);
        $this->assertSame([1, 2, 1], [Objective::find('erect_a_monument')->points(), Objective::find('subdue_the_galaxy')->points(), Objective::find('prove_endurance')->points()]);
        foreach (Objective::all() as $objective) {
            $this->assertNotEmpty($objective->requirement);
            $this->assertContains($objective->phase, ['status', 'action', 'agenda']);
        }
    }

    public static function playerCounts(): iterable
    {
        // number of players, cards each
        foreach ([3 => 2, 4 => 2, 5 => 1, 6 => 1, 7 => 1, 8 => 1] as $players => $cards) {
            yield $players . ' players' => [$players, $cards];
        }
    }

    #[Test]
    #[DataProvider('playerCounts')]
    public function everyoneChoosesTheRightNumberOfCards(int $players, int $cardsEach): void
    {
        $game = $this->game($players);
        $picked = [];
        while (($next = $game->state()->nextToPick()) != null) {
            $picked[] = $next;
            $this->do($game, 'pick_card', ['player' => $next, 'card' => count($picked)]);
        }

        // clockwise, and the second round starts with the speaker again
        $ids = array_keys($game->players);
        $this->assertSame($cardsEach == 2 ? [...$ids, ...$ids] : $ids, $picked);

        $this->nextPhase($game);
        $tradeGoods = array_filter($game->state()->tradeGoods);
        $this->assertSame(array_fill_keys(array_slice(range(1, 8), count($picked)), 1), $tradeGoods);
    }

    #[Test]
    public function tradeGoodsPileUpUntilSomeoneTakesTheCard(): void
    {
        $game = $this->game(6);
        $this->playRound($game, [1, 2, 3, 4, 5, 6]);
        $this->nextPhase($game, true);
        $this->playRound($game, [1, 2, 3, 4, 5, 7]);
        $this->nextPhase($game, true);
        $this->assertSame([6 => 1, 7 => 0, 8 => 2], array_slice($game->state()->tradeGoods, 5, null, true));

        $this->do($game, 'pick_card', ['player' => 'a', 'card' => 8]);
        $this->assertStringContainsString('gained 2 trade goods', $game->state()->log[count($game->state()->log) - 1]['text']);
        // gave back the card, so the trade goods are still there
        $this->do($game, 'return_card', ['card' => 8]);
        $this->assertSame(2, $game->state()->tradeGoods[8]);
        $this->assertSame('a', $game->state()->nextToPick());
    }

    #[Test]
    public function cardsAreChosenClockwiseFromTheSpeaker(): void
    {
        $game = $this->game(5);
        $this->do($game, 'set_speaker', ['player' => 'd']);
        $this->assertSame(['d', 'e', 'a', 'b', 'c'], $game->state()->order());

        $this->do($game, 'pick_card', ['player' => 'd', 'card' => 4]);
        $this->assertRefused(GameException::class, 'already has Construction', fn () => $this->do($game, 'pick_card', ['player' => 'e', 'card' => 4]));
        $this->assertRefused(GameException::class, 'enough', fn () => $this->do($game, 'pick_card', ['player' => 'd', 'card' => 5]));
        $this->assertRefused(NeedsConfirmation::class, 'E\'s turn', fn () => $this->do($game, 'pick_card', ['player' => 'b', 'card' => 5]));
        $this->do($game, 'pick_card', ['player' => 'b', 'card' => 5], true);
        $this->assertSame('e', $game->state()->nextToPick());
        $this->assertRefused(GameException::class, 'E still has to choose', fn () => $this->nextPhase($game));
    }

    #[Test]
    public function turnsFollowTheInitiativeOrderAndSkipWhoeverPassed(): void
    {
        $game = $this->game(5);
        $this->chooseCards($game, [8, 2, 5, 1, 3]);
        $this->assertSame(['d', 'b', 'e', 'c', 'a'], $game->state()->order());

        $turns = [];
        $act = function (string $type) use ($game, &$turns): void {
            $turns[] = $player = $game->state()->current;
            $this->do($game, $type, ['player' => $player], true);
        };
        array_map($act, ['end_turn', 'pass', 'end_turn', 'end_turn', 'end_turn', 'end_turn', 'pass', 'end_turn', 'pass', 'pass', 'end_turn']);
        $this->assertSame(['d', 'b', 'e', 'c', 'a', 'd', 'e', 'c', 'a', 'd', 'c'], $turns);

        // the only one left keeps taking turns
        $this->assertSame('c', $game->state()->current);
        $this->do($game, 'pass', ['player' => 'c'], true);
        $this->assertSame(GamePhase::STATUS, $game->state()->phase);
        $this->assertSame(['d', 'b', 'e', 'c', 'a'], $game->state()->order());
    }

    #[Test]
    public function theLowestOfTwoCardsCounts(): void
    {
        $game = $this->game(3);
        $this->chooseCards($game, [8, 4, 3, 2, 7, 5]);

        $this->assertSame(['a', 'c', 'b'], $game->state()->order());
        $this->do($game, 'play_card', ['card' => 2]);
        // the other one still has to be played
        $this->assertRefused(NeedsConfirmation::class, 'Imperial before passing', fn () => $this->do($game, 'pass', ['player' => 'a']));
        $this->do($game, 'play_card', ['card' => 8]);
        $this->do($game, 'pass', ['player' => 'a']);
        $this->assertSame('c', $game->state()->current);
    }

    #[Test]
    public function onlyTheCurrentPlayerCanEndTheirTurnAndOnlyOnce(): void
    {
        $game = $this->game(6);
        $this->chooseCards($game, [1, 2, 3, 4, 5, 6]);
        $turn = $game->state()->turn;

        $this->assertRefused(GameException::class, 'faster', fn () => $this->do($game, 'end_turn', ['player' => 'b', 'turn' => $turn]));
        $this->do($game, 'end_turn', ['player' => 'a', 'turn' => $turn]);
        $this->assertRefused(GameException::class, 'faster', fn () => $this->do($game, 'end_turn', ['player' => 'b', 'turn' => $turn]));
        $this->assertRefused(NeedsConfirmation::class, 'not A\'s turn', fn () => $this->do($game, 'play_card', ['card' => 1]));
        $this->assertRefused(GameException::class, 'Nobody has Imperial', fn () => $this->do($game, 'play_card', ['card' => 8]));

        // tapping twice doesn't skip the status phase
        $tap = ['phase' => 'action', 'round' => 1];
        $this->do($game, 'next_phase', $tap, true);
        $this->assertRefused(GameException::class, 'faster', fn () => $this->do($game, 'next_phase', $tap, true));
    }

    #[Test]
    public function mistakesInTheTurnOrderCanBeCorrected(): void
    {
        $game = $this->game(6);
        $this->chooseCards($game, [1, 2, 3, 4, 5, 6]);
        $this->do($game, 'pass', ['player' => 'a'], true);
        $this->do($game, 'end_turn', ['player' => 'b']);
        $this->do($game, 'set_turn', ['player' => 'a']);

        $this->assertSame(['a', []], [$game->state()->current, $game->state()->passed]);
        $this->do($game, 'end_turn', ['player' => 'a']);
        $this->assertSame('b', $game->state()->current);

        $this->do($game, 'play_card', ['card' => 2]);
        $this->do($game, 'ready_card', ['card' => 2]);
        $this->assertSame([], $game->state()->playedCards);
    }

    #[Test]
    public function naaluGoesFirstUnlessSomeoneElseHasTheToken(): void
    {
        $game = $this->game(5, [], ['c' => 'The Naalu Collective']);
        $this->chooseCards($game, [1, 2, 8, 4, 5]);
        $this->assertSame(['c', 'a', 'b', 'd', 'e'], $game->state()->order());
        $this->everyonePasses($game);
        $this->nextPhase($game, true);

        $this->do($game, 'set_zero', ['player' => 'e']);
        $this->chooseCards($game, [1, 2, 8, 4, 5]);
        $this->assertSame(['e', 'a', 'b', 'd', 'c'], $game->state()->order());
        $this->everyonePasses($game);
        // returned at the end of the round
        $this->nextPhase($game, true);
        $this->assertSame('c', $game->state()->zeroToken);

        $without = $this->game(5);
        $this->assertRefused(GameException::class, 'Naalu', fn () => $this->do($without, 'set_zero', ['player' => 'a']));
    }

    #[Test]
    public function theAgendaPhaseStartsOnceTheCustodiansAreGone(): void
    {
        $game = $this->game(5, [], ['b' => 'The Argent Flight']);
        $this->reveal($game, self::STAGE_1[0]);
        $this->reveal($game, self::STAGE_1[1]);
        $this->playRound($game, [1, 2, 3, 4, 5]);
        $this->assertTrue($game->state()->needsNewObjective());
        $this->assertRefused(NeedsConfirmation::class, 'new public objective', fn () => $this->nextPhase($game));
        $this->reveal($game, self::STAGE_1[2]);
        $this->nextPhase($game);
        $this->assertSame([2, GamePhase::STRATEGY], [$game->state()->round, $game->state()->phase]);

        $this->chooseCards($game, [1, 2, 3, 4, 5]);
        $this->do($game, 'token', ['token' => 'custodians', 'player' => 'd']);
        $this->do($game, 'set_speaker', ['player' => 'c']);
        $this->everyonePasses($game);
        $this->reveal($game, self::STAGE_1[3]);
        $this->nextPhase($game);

        $this->assertSame([2, GamePhase::AGENDA], [$game->state()->round, $game->state()->phase]);
        // Argent votes first, the speaker last
        $this->assertSame(['b', 'd', 'e', 'a', 'c'], $game->state()->order());
        $this->assertSame(1, $game->state()->points('d'));

        // revealed by an agenda: doesn't count as one of the ten
        $this->reveal($game, self::STAGE_1[4]);
        $this->nextPhase($game);
        $this->assertSame([3, 'c'], [$game->state()->round, $game->state()->nextToPick()]);
        $this->playRound($game, [1, 2, 3, 4, 5]);
        $this->reveal($game, self::STAGE_1[5]);
    }

    #[Test]
    public function objectivesOfStageTwoComeLast(): void
    {
        $game = $this->game(6);
        $this->assertRefused(NeedsConfirmation::class, 'Only 0 of the 5', fn () => $this->reveal($game, self::STAGE_2[0]));
        foreach (array_slice(self::STAGE_1, 0, 5) as $objective) {
            $this->reveal($game, $objective);
        }
        $this->assertRefused(GameException::class, 'already been revealed', fn () => $this->reveal($game, self::STAGE_1[0]));
        $this->assertRefused(NeedsConfirmation::class, 'only 5 objectives of stage 1', fn () => $this->reveal($game, self::STAGE_1[5]));
        $this->reveal($game, self::STAGE_2[0]);

        $this->do($game, 'hide', ['objective' => self::STAGE_2[0]]);
        $this->assertNotContains(self::STAGE_2[0], $game->state()->revealed);
    }

    #[Test]
    public function everyoneScoresOnePublicAndOneSecretObjectivePerStatusPhase(): void
    {
        $game = $this->game(6);
        $this->reveal($game, self::STAGE_1[0]);
        $this->reveal($game, self::STAGE_1[1]);
        $this->assertRefused(NeedsConfirmation::class, 'status phase or with Imperial', fn () => $this->score($game, 'a', self::STAGE_1[0]));
        $this->playRound($game, [1, 2, 3, 4, 5, 6]);

        $this->score($game, 'a', self::STAGE_1[0]);
        $this->score($game, 'b', self::STAGE_1[0]);
        $this->assertRefused(GameException::class, 'already scored', fn () => $this->score($game, 'a', self::STAGE_1[0]));
        $this->assertRefused(NeedsConfirmation::class, 'already scored a public', fn () => $this->score($game, 'a', self::STAGE_1[1]));
        $this->assertRefused(GameException::class, 'not been revealed', fn () => $this->score($game, 'a', self::STAGE_1[2]));

        // changed their mind
        $this->do($game, 'unscore', ['player' => 'a', 'objective' => self::STAGE_1[0]]);
        $this->score($game, 'a', self::STAGE_1[1]);

        $this->score($game, 'a', 'mine_rare_metals');
        $this->assertRefused(GameException::class, 'A already scored', fn () => $this->score($game, 'b', 'mine_rare_metals'));
        $this->assertRefused(NeedsConfirmation::class, 'already scored a secret', fn () => $this->score($game, 'a', 'forge_an_alliance'));
        // forgot to enter this in the action phase
        $this->score($game, 'a', 'prove_endurance');
        $this->score($game, 'a', 'brave_the_void');
        $this->assertRefused(NeedsConfirmation::class, '3 secret objectives', fn () => $this->score($game, 'a', 'darken_the_skies'));

        $this->reveal($game, self::STAGE_1[2]);
        $this->assertRefused(NeedsConfirmation::class, 'only just been revealed', fn () => $this->score($game, 'c', self::STAGE_1[2]));
        $this->assertRefused(NeedsConfirmation::class, 'already been revealed in this status phase', fn () => $this->reveal($game, self::STAGE_1[3]));
        $this->assertSame([4, 1, 0], [$game->state()->points('a'), $game->state()->points('b'), $game->state()->points('c')]);
    }

    #[Test]
    public function imperialScoresOneExtraObjective(): void
    {
        $game = $this->game(6);
        $this->reveal($game, self::STAGE_1[0]);
        $this->reveal($game, self::STAGE_1[1]);
        $this->chooseCards($game, [8, 2, 3, 4, 5, 6]);
        while ($game->state()->current !== 'a') {
            $this->do($game, 'end_turn', ['player' => $game->state()->current]);
        }

        $this->assertRefused(NeedsConfirmation::class, 'with Imperial', fn () => $this->score($game, 'a', self::STAGE_1[0]));
        $this->do($game, 'play_card', ['card' => 8]);
        $this->assertRefused(NeedsConfirmation::class, 'with Imperial', fn () => $this->score($game, 'b', self::STAGE_1[0]));
        $this->score($game, 'a', self::STAGE_1[0]);
        $this->assertRefused(NeedsConfirmation::class, 'with Imperial', fn () => $this->score($game, 'a', self::STAGE_1[1]));

        // doesn't count for the status phase
        $this->everyonePasses($game);
        $this->score($game, 'a', self::STAGE_1[1]);
        $this->assertSame(2, $game->state()->points('a'));
    }

    #[Test]
    public function aSecretObjectiveCanBecomePublic(): void
    {
        $game = $this->game(6);
        $this->score($game, 'a', 'seize_an_icon');
        $this->assertSame(['seize_an_icon'], $game->state()->secretsOf('a'));
        $this->reveal($game, 'seize_an_icon');

        // no longer counts as one of the three secret objectives
        $this->assertSame([], $game->state()->secretsOf('a'));
        $this->playRound($game, [1, 2, 3, 4, 5, 6]);
        $this->score($game, 'b', 'seize_an_icon');
        $this->assertSame([1, 1], [$game->state()->points('a'), $game->state()->points('b')]);
        $this->assertRefused(GameException::class, 'A and B already scored', fn () => $this->do($game, 'hide', ['objective' => 'seize_an_icon']));
    }

    #[Test]
    public function pointsCanMoveToAnotherPlayer(): void
    {
        $game = $this->game(6);
        $this->do($game, 'support', ['from' => 'a', 'player' => 'b']);
        $this->do($game, 'support', ['from' => 'c', 'player' => 'b']);
        $this->do($game, 'token', ['token' => 'shard', 'player' => 'b']);
        $this->points($game, 'b', 2);
        $this->assertSame(5, $game->state()->points('b'));
        $this->assertRefused(GameException::class, 'B already has', fn () => $this->do($game, 'support', ['from' => 'a', 'player' => 'd']));
        $this->assertRefused(GameException::class, 'their own', fn () => $this->do($game, 'support', ['from' => 'd', 'player' => 'd']));

        $this->do($game, 'token', ['token' => 'shard', 'player' => 'e']);
        $this->do($game, 'support', ['from' => 'a']);
        $this->assertSame([3, 1], [$game->state()->points('b'), $game->state()->points('e')]);

        // every source can be removed with the action that comes with it
        foreach ($game->state()->pointsFrom('b') as $source) {
            $game->act($source['undo'], 'Someone', $this->now);
        }
        $this->assertSame([], $game->state()->pointsFrom('b'));

        $this->points($game, 'b', -2);
        $this->assertSame(0, $game->state()->points('b'));
        $this->assertRefused(GameException::class, 'Choose where', fn () => $this->do($game, 'token', ['token' => 'orthodoxy', 'player' => 'b']));
    }

    #[Test]
    public function theCustodiansOnlyCountOnce(): void
    {
        $game = $this->game(6);
        $this->do($game, 'token', ['token' => 'custodians', 'player' => 'b']);
        $this->assertRefused(NeedsConfirmation::class, 'B already got', fn () => $this->do($game, 'token', ['token' => 'custodians', 'player' => 'c']));
    }

    #[Test]
    public function theGameEndsAsSoonAsSomeoneHasEnoughPoints(): void
    {
        $game = $this->game(6);
        $this->chooseCards($game, [6, 5, 4, 3, 2, 1]);
        $this->points($game, 'a', 9);
        $this->assertNull($game->state()->verdict());
        $this->points($game, 'a', 3);
        $this->points($game, 'f', 10);

        // a got there first, even though f has the lower initiative
        $verdict = $game->state()->verdict();
        $this->assertSame([['a'], true], [$verdict['winners'], $verdict['now']]);
        $this->assertSame(10, $game->state()->points('a'));

        $this->do($game, 'finish');
        $this->assertSame([GamePhase::FINISHED, ['a'], 'a'], [$game->state()->phase, $game->state()->winners, $game->state()->order()[0]]);
        $this->assertRefused(GameException::class, 'over', fn () => $this->points($game, 'a', 1));

        $game->undo($game->revision());
        $this->assertSame(GamePhase::ACTION, $game->state()->phase);
        $this->do($game, 'finish', ['winners' => ['f']]);
        $this->assertSame(['f'], $game->state()->winners);
    }

    #[Test]
    public function initiativeDecidesWhoWinsInTheStatusPhase(): void
    {
        $game = $this->game(6);
        $this->reveal($game, self::STAGE_1[0]);
        $this->reveal($game, self::STAGE_1[1]);
        $this->points($game, 'a', 9);
        $this->points($game, 'e', 9);
        $this->points($game, 'f', 8);
        $this->playRound($game, [6, 5, 4, 3, 2, 1]);

        $this->score($game, 'a', self::STAGE_1[0]);
        $verdict = $game->state()->verdict();
        $this->assertSame(['a'], $verdict['winners']);
        $this->assertStringContainsString('F, E, D, C and B would score before them', $verdict['text']);

        // f is first, but that's not enough
        $this->score($game, 'f', self::STAGE_1[1]);
        $this->assertSame(['a'], $game->state()->verdict()['winners']);
        $this->score($game, 'e', self::STAGE_1[1]);
        $this->assertSame(['e'], $game->state()->verdict()['winners']);
        $this->assertStringNotContainsString('would score', $game->state()->verdict()['text']);

        // still the same winner if they keep playing
        $this->nextPhase($game, true);
        $this->assertSame(['e'], $game->state()->verdict()['winners']);
    }

    #[Test]
    public function whoeverAlreadyHadEnoughPointsWinsBeforeTheStatusPhase(): void
    {
        $game = $this->game(6);
        $this->reveal($game, self::STAGE_1[0]);
        $this->points($game, 'f', 9);
        $this->chooseCards($game, [6, 5, 4, 3, 2, 1]);
        $this->points($game, 'a', 10);
        $this->everyonePasses($game);
        $this->score($game, 'f', self::STAGE_1[0]);

        $this->assertSame(['a'], $game->state()->verdict()['winners']);
    }

    #[Test]
    public function alliancesNeedFourteenAndTenPoints(): void
    {
        $game = $this->game(6, ['alliance' => true, 'target' => 14]);
        $this->points($game, 'a', 10);
        $this->points($game, 'a', 4);
        $this->points($game, 'b', 9);
        $this->assertNull($game->state()->verdict());
        $this->points($game, 'c', 10);
        $this->points($game, 'd', 10);
        $this->assertNull($game->state()->verdict());
        $this->points($game, 'b', 1);
        $this->assertSame(['a', 'b'], $game->state()->verdict()['winners']);

        // it doesn't matter which of them is chosen
        $this->do($game, 'finish', ['winners' => ['b']]);
        $this->assertSame(['a', 'b'], $game->state()->winners);
    }

    #[Test]
    public function theGameEndsWhenThereAreNoObjectivesLeft(): void
    {
        $game = $this->game(5);
        foreach ([...array_slice(self::STAGE_1, 0, 5), ...self::STAGE_2] as $i => $objective) {
            if ($i >= 2) {
                $this->playRound($game, [5, 4, 3, 2, 1]);
                $this->assertNull($game->state()->verdict());
            }
            $this->reveal($game, $objective);
            if ($i >= 2) {
                $this->nextPhase($game);
            }
        }

        $this->assertSame(9, $game->state()->round);
        $this->points($game, 'a', 5);
        $this->points($game, 'b', 5);
        $this->assertNull($game->state()->verdict());
        $this->playRound($game, [5, 4, 3, 2, 1]);

        // tied, so the lowest initiative wins
        $verdict = $game->state()->verdict();
        $this->assertSame(['objectives', ['b']], [$verdict['reason'], $verdict['winners']]);
        $this->assertFalse($game->state()->needsNewObjective());
        $this->assertRefused(NeedsConfirmation::class, 'should end here', fn () => $this->nextPhase($game));
    }

    #[Test]
    public function civilizedSocietyEndsAfterTheStatusPhase(): void
    {
        $game = $this->game(5, ['galactic_events' => ['civilized_society']]);
        foreach ([...self::STAGE_2, ...array_slice(self::STAGE_1, 0, 5)] as $objective) {
            $this->reveal($game, $objective);
        }
        $this->playRound($game, [1, 2, 3, 4, 5]);
        $this->assertNull($game->state()->verdict());
        $this->score($game, 'a', self::STAGE_1[0]);
        $this->score($game, 'a', self::STAGE_1[1]);
        $this->nextPhase($game);

        $this->chooseCards($game, [1, 2, 3, 4, 5]);
        $this->points($game, 'b', 10);
        $this->assertSame([[], false], [$game->state()->verdict()['winners'], $game->state()->verdict()['now']]);
        $this->assertRefused(GameException::class, 'Choose who won', fn () => $this->do($game, 'finish'));

        $this->everyonePasses($game);
        $this->assertSame(['b'], $game->state()->verdict()['winners']);
        $this->points($game, 'c', 10);
        $this->assertSame([], $game->state()->verdict()['winners']);
        $this->score($game, 'c', self::STAGE_2[0]);
        $this->assertSame([['c'], 12], [$game->state()->verdict()['winners'], $game->state()->points('c')]);
    }

    #[Test]
    public function aCardOfAnEliminatedPlayerCantBeReadied(): void
    {
        $game = $this->game(5);
        $this->chooseCards($game, [1, 2, 3, 4, 5]);
        $this->do($game, 'play_card', ['card' => '1']);
        $this->do($game, 'eliminate', ['player' => 'a'], true);

        $this->assertSame([], $game->state()->playedCards);
        $this->assertRefused(GameException::class, 'has not been played', fn () => $this->do($game, 'ready_card', ['card' => '1']));
    }

    #[Test]
    public function eliminatedPlayersNoLongerTakePart(): void
    {
        $game = $this->game(5);
        $this->do($game, 'support', ['from' => 'a', 'player' => 'b']);
        $this->do($game, 'support', ['from' => 'c', 'player' => 'a']);
        $this->chooseCards($game, [1, 2, 3, 4, 5]);
        $this->assertRefused(NeedsConfirmation::class, 'A is out', fn () => $this->do($game, 'eliminate', ['player' => 'a']));
        $this->do($game, 'eliminate', ['player' => 'a'], true);

        $state = $game->state();
        $this->assertSame(['b', 'b', [], 0], [$state->current, $state->speaker, $state->supports, $state->points('b')]);
        $this->assertSame(['b', 'c', 'd', 'e', 'a'], $state->order());
        $this->assertRefused(GameException::class, 'eliminated', fn () => $this->points($game, 'a', 1));

        // still one card each, because the game started with five players
        $this->everyonePasses($game);
        $this->nextPhase($game, true);
        $this->chooseCards($game, [1, 2, 3, 4]);

        foreach (['b', 'c', 'd'] as $player) {
            $this->assertNull($game->state()->verdict());
            $this->do($game, 'eliminate', ['player' => $player], true);
        }
        $this->assertSame([['e'], 'e'], [$game->state()->verdict()['winners'], $game->state()->current]);
    }

    #[Test]
    public function theClockCountsTheTimeOfTheRightPlayer(): void
    {
        $game = $this->game(5);
        $wait = function (int $seconds): void { $this->now += $seconds; };

        $wait(600);
        // setup doesn't count
        $this->do($game, 'pick_card', ['player' => 'a', 'card' => 1]);
        $wait(10);
        $this->do($game, 'pick_card', ['player' => 'b', 'card' => 2]);
        $this->do($game, 'pick_card', ['player' => 'c', 'card' => 3]);
        $this->do($game, 'pick_card', ['player' => 'd', 'card' => 4]);
        $this->do($game, 'pick_card', ['player' => 'e', 'card' => 5]);
        $wait(5);
        $this->nextPhase($game);
        $wait(60);
        $this->do($game, 'pause');
        $wait(3600);
        $this->do($game, 'resume');
        $wait(1);
        $this->do($game, 'end_turn', ['player' => 'a']);
        $wait(20);

        $state = $game->state();
        $state->advanceClock($this->now);
        $this->assertSame(['a' => 61, 'b' => 30, 'c' => 0, 'd' => 0, 'e' => 0], $state->seconds);
        $this->assertSame([5, 20], [$state->tableSeconds, $state->turnSeconds]);

        // forgot to turn it on again
        $this->do($game, 'pause');
        $wait(100);
        $this->do($game, 'end_turn', ['player' => 'b']);
        $wait(7);
        $state = $game->state();
        $state->advanceClock($this->now);
        $this->assertSame([30, 7, false], [$state->seconds['b'], $state->seconds['c'], $state->paused]);
    }

    #[Test]
    public function undoOnlyWorksIfNothingHasChanged(): void
    {
        $game = $this->game(5);
        $this->points($game, 'a', 1);
        $old = $game->revision();
        $this->points($game, 'b', 1);

        $this->assertRefused(GameException::class, 'faster', fn () => $game->undo($old));
        $game->undo($game->revision());
        // same number of actions as before, but not the same game
        $this->assertNotSame($old, $game->revision());
        $game->undo($game->revision());
        $this->assertRefused(GameException::class, 'nothing to undo', fn () => $game->undo($game->revision()));
    }

    #[Test]
    #[TestWith([3])]
    #[TestWith([4])]
    #[TestWith([5])]
    #[TestWith([6])]
    #[TestWith([7])]
    #[TestWith([8])]
    public function randomGamesNeverGetStuck(int $players): void
    {
        for ($seed = 1; $seed <= 5; $seed++) {
            mt_srand($seed * 100 + $players);
            $alliance = $players % 2 == 0 && $seed % 3 == 0;
            $game = $this->game($players, [
                'alliance' => $alliance,
                'target' => $alliance ? 14 : 10,
                'galactic_events' => $seed % 4 == 0 ? ['civilized_society'] : [],
            ], $seed % 2 ? ['b' => 'The Naalu Collective', 'c' => 'The Argent Flight'] : []);

            for ($step = 0; $step < 1500 && $game->state()->phase != GamePhase::FINISHED; $step++) {
                $check = $step % 10 == 0;
                $before = $check ? $this->snapshot($game) : [];
                $time = $this->now;
                $this->randomStep($game);
                $this->assertStateMakesSense($game);

                if ($check) {
                    $actions = $game->toFileContent();
                    $game->undo($game->revision());
                    $this->assertSame($before, $this->snapshot($game, $time));
                    // continue with the same thing
                    $game = Game::fromJson(json_decode($actions, true));
                }
            }

            $this->assertSame(GamePhase::FINISHED, $game->state()->phase, 'Game ' . $seed . ' did not end');
            $this->assertNotEmpty($game->state()->winners);
        }
        mt_srand();
    }

    private function snapshot(Game $game, ?int $time = null): array
    {
        $view = (new GameView($game, $time ?? $this->now))->toArray();
        unset($view['revision'], $view['version']);

        return json_decode(json_encode($view), true);
    }

    private function randomStep(Game $game): void
    {
        $state = $game->state();
        $this->now += mt_rand(0, 300);
        $verdict = $state->verdict();
        if ($verdict != null && $verdict['now']) {
            $this->do($game, 'finish', ['winners' => $verdict['winners'] ?: array_values($state->groups())[0]]);

            return;
        }

        $alive = array_values(array_diff(array_keys($game->players), $state->eliminated));
        $player = $alive[array_rand($alive)];
        if (mt_rand(1, 5) == 1) {
            $secrets = array_keys(array_filter(Objective::all(), fn (Objective $o) => $o->isSecret() && empty($state->scored[$o->id])));
            match (mt_rand(1, 6)) {
                1 => empty($secrets) ? $this->points($game, $player, 1) : $this->score($game, $player, $secrets[array_rand($secrets)], true),
                2 => $this->do($game, 'token', isset($state->tokens['custodians']) ? ['token' => 'custodians'] : ['token' => 'custodians', 'player' => $player]),
                3 => $state->speaker === $player ? $this->points($game, $player, 1) : $this->do($game, 'set_speaker', ['player' => $player]),
                4 => count($alive) > 2 && mt_rand(1, 10) == 1 ? $this->do($game, 'eliminate', ['player' => $player], true) : $this->points($game, $player, 1),
                5 => $this->do($game, $state->paused ? 'resume' : 'pause'),
                6 => $this->points($game, $player, mt_rand(0, 1) ? 2 : -1),
            };

            return;
        }

        switch ($state->phase) {
            case GamePhase::STRATEGY:
                $free = array_diff(array_keys(GameState::CARDS), array_keys($state->cards));
                $state->nextToPick() == null
                    ? $this->nextPhase($game)
                    : $this->do($game, 'pick_card', ['player' => $state->nextToPick(), 'card' => $free[array_rand($free)]]);

                break;
            case GamePhase::ACTION:
                $unplayed = array_diff($state->cardsOf($state->current), $state->playedCards);
                if (! empty($unplayed) && mt_rand(0, 1)) {
                    $this->do($game, 'play_card', ['card' => array_values($unplayed)[0]]);
                } else {
                    $this->do($game, empty($unplayed) && mt_rand(0, 1) ? 'pass' : 'end_turn', ['player' => $state->current, 'turn' => $state->turn]);
                }

                break;
            case GamePhase::STATUS:
                if ($state->needsNewObjective()) {
                    $stage = count(array_filter($state->revealed, fn (string $id) => Objective::find($id)->stage == 1)) < 5 ? 1 : 2;
                    $left = array_filter(Objective::all(), fn (Objective $o) => $o->stage == $stage && ! in_array($o->id, $state->revealed));
                    $this->reveal($game, array_rand($left), true);
                } else {
                    $this->nextPhase($game, true);
                }

                break;
            default:
                $this->nextPhase($game);
        }
    }

    private function assertStateMakesSense(Game $game): void
    {
        $state = $game->state();
        $alive = array_values(array_diff(array_keys($game->players), $state->eliminated));

        $this->assertEqualsCanonicalizing(array_keys($game->players), $state->order());
        $this->assertContains($state->speaker, $alive);
        $this->assertSame($state->phase == GamePhase::ACTION, $state->current != null);
        if ($state->current != null) {
            $this->assertContains($state->current, $alive);
            $this->assertNotContains($state->current, $state->passed);
        }
        if ($state->phase == GamePhase::AGENDA) {
            $argent = array_find_key($game->players, fn (GamePlayer $p) => $p->faction == 'The Argent Flight');
            $last = $alive[count($alive) - 1] === $argent || count($alive) == 1 ? null : $state->speaker;
            if ($last != null && $last !== $argent) {
                $this->assertSame($last, $state->order()[count($alive) - 1]);
            }
        }
        foreach ($alive as $player) {
            $this->assertGreaterThanOrEqual(0, $state->points($player));
            $this->assertLessThanOrEqual($state->cardsPerPlayer(), count($state->cardsOf($player)));
        }
    }
}
