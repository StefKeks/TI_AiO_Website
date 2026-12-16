<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Draft;
use App\Draft\Exceptions\InvalidDraftSettingsException;
use App\Draft\Pick;
use App\Draft\PickCategory;
use App\Event\Commands\CreateEvent;
use App\Event\Commands\OpenTables;
use App\Http\ErrorResponse;
use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\Edition;
use App\TwilightImperium\Faction;
use App\TwilightImperium\Keleres;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * Goes through the same requests as the event page does
 */
class EventTest extends TestCase
{
    /** @var array<string> */
    private array $eventIds = [];

    #[After]
    public function deleteFiles(): void
    {
        foreach ($this->eventIds as $id) {
            foreach (app()->events()->load($id)->tables as $table) {
                if ($table->isOpen()) {
                    app()->repository->delete($table->draftId);
                }
            }
            app()->events()->delete($id);
        }
    }

    private function names(int $count): array
    {
        return array_map(fn (int $i) => 'Player ' . $i, range(1, $count));
    }

    private function createEvent(
        int $tables,
        BanSettings $bans,
        array $settings = [],
        int $players = 6,
        bool $seatInOrder = true,
    ): Event {
        $perTable = intdiv($players, $tables);
        $event = (new CreateEvent(
            DraftSettingsFactory::make([
                'playerNames' => $this->names($players),
                'numberOfSlices' => $perTable + 1,
                'numberOfFactions' => $perTable + 3,
                'minimumTwoAlphaBetaWormholes' => false,
                'minimumLegendaryPlanets' => 0,
                ...$settings,
            ]),
            $tables,
            $bans,
            $seatInOrder,
        ))->handle();
        $this->eventIds[] = $event->id;

        return $event;
    }

    private function request(string $route, array $data): HttpResponse
    {
        $_POST = $data;

        try {
            return app()->handlerForRequest($route)->handle();
        } finally {
            $_POST = [];
        }
    }

    private function claim(Event $event, EventPlayer $player): string
    {
        $response = $this->request('/api/event/claim', ['event' => $event->id, 'player' => $player->id->value]);
        $this->assertSame(200, $response->code);

        return json_decode($response->getBody(), true)['secret'];
    }

    private function vote(Event $event, EventPlayer $player, array $ballot): HttpResponse
    {
        return $this->request('/api/event/vote', [
            'event' => $event->id,
            'player' => $player->id->value,
            'secret' => $this->claim($event, $player),
            'ballot' => $ballot,
        ]);
    }

    /** @return array<Draft> */
    private function drafts(Event $event): array
    {
        return array_map(
            fn (EventTable $t) => app()->repository->load($t->draftId),
            app()->events()->load($event->id)->tables,
        );
    }

    /** @return array<string> */
    private function factionNames(Draft $draft): array
    {
        return array_map(fn (Faction $f) => $f->name, $draft->factionPool);
    }

    #[Test]
    public function itCreatesTheSameDraftForEveryTable(): void
    {
        $event = $this->createEvent(3, new BanSettings(0), players: 18, seatInOrder: false);
        $drafts = $this->drafts($event);

        $this->assertCount(3, $drafts);
        $names = [];
        foreach ($drafts as $i => $draft) {
            $data = $draft->toArray();
            $this->assertSame($drafts[0]->toArray()['slices'], $data['slices']);
            $this->assertSame($drafts[0]->toArray()['factions'], $data['factions']);
            $this->assertCount(6, $draft->players);
            $this->assertSame(array_key_first($draft->players), $draft->currentPlayerId->value);
            $this->assertStringEndsWith('Table ' . ($i + 1), (string) $draft->settings->name);
            $this->assertSame($event->id, $draft->eventId);
            array_push($names, ...$draft->settings->playerNames);
        }
        $this->assertEqualsCanonicalizing($this->names(18), $names);
        $this->assertNotSame($drafts[0]->id, $drafts[1]->id);
    }

    #[Test]
    public function itCanFillTablesInOrder(): void
    {
        $drafts = $this->drafts($this->createEvent(2, new BanSettings(0)));

        $this->assertSame(['Player 1', 'Player 2', 'Player 3'], $drafts[0]->settings->playerNames);
        $this->assertSame(['Player 4', 'Player 5', 'Player 6'], $drafts[1]->settings->playerNames);
    }

    #[Test]
    public function itKeepsPresetTeamsAtTheSameTable(): void
    {
        $event = $this->createEvent(2, new BanSettings(0), [
            'allianceMode' => true,
            'allianceTeamMode' => AllianceTeamMode::PRESET,
        ], 16, false);

        foreach ($this->drafts($event) as $draft) {
            $teams = [];
            foreach ($draft->players as $player) {
                $teams[$player->team][] = (int) explode(' ', $player->name)[1];
            }
            $this->assertCount(4, $teams);
            foreach ($teams as $team) {
                sort($team);
                $this->assertSame(1, $team[0] % 2);
                $this->assertSame($team[0] + 1, $team[1]);
            }
        }
    }

    public static function invalidEvents(): iterable
    {
        yield 'uneven tables' => [2, 0, 7, [], "can't be divided evenly"];
        yield 'no tables' => [0, 0, 6, [], 'Number of tables'];
        yield 'too many players' => [1, 1, 9, [], 'Maximum 8 players'];
        yield 'too few players' => [2, 0, 4, [], 'at least 3 players'];
        yield 'negative bans' => [1, -1, 6, [], 'negative'];
        yield 'too many bans' => [1, 9, 6, ['factionSets' => [Edition::BASE_GAME]], 'Not enough factions'];
        yield 'duplicate name at another table' => [
            2, 0, 6, ['playerNames' => ['A', 'B', 'C', 'A', 'D', 'E']], 'not unique',
        ];
        yield 'bans leave less factions than players' => [
            1, 1, 3,
            [
                'numberOfFactions' => 3,
                'customFactions' => ['The Arborec', 'The Barony of Letnev', 'The Clan of Saar'],
            ],
            'only 2 are left for 3 players',
        ];
    }

    #[Test]
    #[DataProvider('invalidEvents')]
    public function itRejectsImpossibleEvents(int $tables, int $bans, int $players, array $settings, string $error): void
    {
        try {
            (new CreateEvent(DraftSettingsFactory::make([
                'playerNames' => $this->names($players),
                'numberOfFactions' => 9,
                'minimumLegendaryPlanets' => 0,
                ...$settings,
            ]), $tables, new BanSettings($bans)))->handle();
        } catch (EventException|InvalidDraftSettingsException $e) {
            $this->assertStringContainsString($error, $e->getMessage());

            return;
        }
        $this->fail('Event should not have been created');
    }

    #[Test]
    public function itStartsAllTablesAfterASharedVote(): void
    {
        $event = $this->createEvent(2, new BanSettings(1));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        $players = array_values($event->players);

        foreach ($players as $i => $player) {
            foreach (app()->events()->load($event->id)->tables as $table) {
                $this->assertFalse($table->isOpen());
            }
            $response = $this->vote($event, $player, array_slice($factions, 0, 3));
            $this->assertSame(200, $response->code);

            // nothing is revealed until everyone has voted
            if ($i < count($players) - 1) {
                $this->assertStringNotContainsString($factions[0], $response->getBody());
            }
        }

        foreach ($this->drafts($event) as $draft) {
            $this->assertSame([$factions[0]], $draft->bannedFactions);
            // what's left of the factions that were drawn before the vote
            $this->assertCount(6, $factions);
            $this->assertSame(array_slice($factions, 1), $this->factionNames($draft));
            $this->assertSame(5, $draft->settings->numberOfFactions);

            // players are still recognised in the draft
            foreach ($draft->players as $id => $player) {
                $this->assertTrue($player->claimed);
                $this->assertSame($event->players[$id]->name, $player->name);
                $this->assertNotNull($draft->secrets->secretById($player->id));
            }
        }
        $this->assertSame([], app()->events()->load($event->id)->ballots);
    }

    #[Test]
    public function votesFromBeforeFactionsWereDrawnFirstStillWork(): void
    {
        $event = $this->createEvent(1, new BanSettings(1), players: 4);
        $data = json_decode($event->toFileContent(), true);
        unset($data['faction_pool']);
        $old = Event::fromJson($data);
        $this->assertGreaterThan(20, count($old->votableFactions()));

        $ballot = array_map(fn (Faction $f) => $f->name, array_slice($old->votableFactions(), 0, 3));
        foreach ($old->players as $player) {
            $secret = $old->claim($player->id);
            $old->vote($player->id, $secret, $ballot);
        }
        (new OpenTables($old))->handle();
        $draft = app()->repository->load($old->tables[0]->draftId);
        app()->repository->delete($draft->id);

        $this->assertSame([$ballot[0]], $draft->bannedFactions);
        $this->assertNotContains($ballot[0], $this->factionNames($draft));
        $this->assertCount(7, $draft->factionPool);
    }

    #[Test]
    public function allDrawnFactionsStayIfNobodyVotes(): void
    {
        $event = $this->createEvent(2, new BanSettings(2));
        $this->request('/api/event/close', ['event' => $event->id, 'admin' => $event->secrets->adminSecret]);

        foreach ($this->drafts($event) as $draft) {
            $this->assertSame([], $draft->bannedFactions);
            $this->assertSame(
                array_map(fn (Faction $f) => $f->name, $event->votableFactions()),
                $this->factionNames($draft),
            );
        }
    }

    #[Test]
    public function bansNeverLeaveTheKeleresWithoutAHomeSystem(): void
    {
        $special = [Keleres::NAME, ...array_keys(Keleres::HEROES)];
        for ($seed = 1; $seed <= 25; $seed++) {
            // 8 factions for 6 players, 2 get banned: everything that's left is played
            $event = $this->createEvent(1, new BanSettings(2), [
                'seed' => $seed,
                'numberOfFactions' => 8,
                'customFactions' => $special,
            ]);
            $names = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
            $this->assertCount(8, array_unique($names));
            $this->assertNotEmpty(array_diff($special, $names));
        }
    }

    #[Test]
    public function factionsStayTheSameWhileATableIsVoting(): void
    {
        $event = $this->createEvent(2, new BanSettings(1, VoteScope::TABLE));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        $vote = function (int $table) use ($event, $factions): void {
            foreach ($event->playersAt($event->tables[$table]) as $player) {
                $this->vote($event, $player, array_slice($factions, 0, 3));
            }
        };
        $vote(0);
        $regenerate = [
            'id' => app()->events()->load($event->id)->tables[0]->draftId,
            'admin' => $event->secrets->adminSecret,
        ];

        $this->assertSame(400, $this->request('/api/regenerate', [...$regenerate, 'factions' => 'true'])->code);
        $this->assertSame(200, $this->request('/api/regenerate', [...$regenerate, 'slices' => 'true'])->code);

        $vote(1);
        $drafts = $this->drafts($event);
        $this->assertSame(array_slice($factions, 1), $this->factionNames($drafts[0]));
        $this->assertSame(array_slice($factions, 1), $this->factionNames($drafts[1]));
        $this->assertSame($drafts[0]->toArray()['slices'], $drafts[1]->toArray()['slices']);

        $this->assertSame(200, $this->request('/api/regenerate', [...$regenerate, 'factions' => 'true'])->code);
        $this->assertCount(5, $this->drafts($event)[1]->factionPool);
    }

    #[Test]
    public function itSavesVotesWithoutNames(): void
    {
        $event = $this->createEvent(2, new BanSettings(1));
        $ballot = array_map(fn (Faction $f) => $f->name, array_slice($event->votableFactions(), 0, 3));
        $this->vote($event, array_values($event->players)[0], $ballot);

        $this->assertSame(
            [['table' => null, 'ranking' => $ballot, 'galactic_events' => []]],
            app()->events()->load($event->id)->ballots,
        );
    }

    #[Test]
    public function tablesCanVoteSeparately(): void
    {
        $event = $this->createEvent(2, new BanSettings(1, VoteScope::TABLE));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        [$first, $second] = $event->tables;

        foreach ($event->playersAt($first) as $player) {
            $this->vote($event, $player, array_slice($factions, 0, 3));
        }
        $reloaded = app()->events()->load($event->id);
        $this->assertTrue($reloaded->tables[0]->isOpen());
        $this->assertFalse($reloaded->tables[1]->isOpen());

        foreach ($event->playersAt($second) as $player) {
            $this->vote($event, $player, array_slice($factions, 3, 3));
        }

        $drafts = $this->drafts($event);
        $this->assertSame([$factions[0]], $drafts[0]->bannedFactions);
        $this->assertSame([$factions[3]], $drafts[1]->bannedFactions);
        $this->assertSame($drafts[0]->toArray()['slices'], $drafts[1]->toArray()['slices']);
        // apart from the bans, the factions are the same
        $this->assertLessThanOrEqual(
            2,
            count(array_diff($this->factionNames($drafts[0]), $this->factionNames($drafts[1]))),
        );
    }

    #[Test]
    public function aSingleTableHasNothingToDivide(): void
    {
        $event = $this->createEvent(1, new BanSettings(1, VoteScope::SHARED, TieBreak::BOTH));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());

        foreach (array_values($event->players) as $i => $player) {
            $this->vote($event, $player, [$factions[$i % 2], $factions[2], $factions[3]]);
        }

        $result = app()->events()->load($event->id)->tables[0]->banResult;
        $this->assertCount(1, $result->banned);
        $this->assertSame(BanResult::DECIDED_BY_RANDOM, $result->decidedBy);
    }

    #[Test]
    #[DataProvider('dividingTieBreaks')]
    public function tiesCanBeDividedOverTheTables(TieBreak $tieBreak): void
    {
        $event = $this->createEvent(2, new BanSettings(1, VoteScope::SHARED, $tieBreak));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());

        foreach (array_values($event->players) as $i => $player) {
            $this->vote($event, $player, [$factions[$i % 2], $factions[2], $factions[3]]);
        }

        $drafts = $this->drafts($event);
        $this->assertEqualsCanonicalizing(
            [$factions[0], $factions[1]],
            [...$drafts[0]->bannedFactions, ...$drafts[1]->bannedFactions],
        );
        foreach ($drafts as $draft) {
            $this->assertNotContains($draft->bannedFactions[0], $this->factionNames($draft));
        }
    }

    public static function dividingTieBreaks(): iterable
    {
        yield 'split' => [TieBreak::SPLIT];
        yield 'both' => [TieBreak::BOTH];
    }

    #[Test]
    public function itRefusesInvalidVotes(): void
    {
        $event = $this->createEvent(1, new BanSettings(1));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        [$player, $other] = array_values($event->players);
        $vote = ['event' => $event->id, 'player' => $player->id->value, 'secret' => $this->claim($event, $player)];
        $valid = array_slice($factions, 0, 3);

        $invalidBallots = [
            null, 'text', [], [$valid], array_slice($factions, 0, 2), array_slice($factions, 0, 4),
            [$factions[0], $factions[0], $factions[1]], [$factions[0], $factions[1], 'Nope'],
        ];
        foreach ($invalidBallots as $ballot) {
            $this->assertSame(400, $this->request('/api/event/vote', [...$vote, 'ballot' => $ballot])->code);
        }

        $asSomeoneElse = [...$vote, 'player' => $other->id->value, 'ballot' => $valid];
        $this->assertSame(403, $this->request('/api/event/vote', $asSomeoneElse)->code);

        $this->assertSame(200, $this->request('/api/event/vote', [...$vote, 'ballot' => $valid])->code);
        $this->assertSame(400, $this->request('/api/event/vote', [...$vote, 'ballot' => $valid])->code);
        $this->assertCount(1, app()->events()->load($event->id)->ballots);
    }

    #[Test]
    public function nobodyCanVoteTwiceByClaimingAgain(): void
    {
        $event = $this->createEvent(1, new BanSettings(1));
        $ballot = array_map(fn (Faction $f) => $f->name, array_slice($event->votableFactions(), 0, 3));
        $player = array_values($event->players)[0];
        $this->vote($event, $player, $ballot);

        $unclaim = ['event' => $event->id, 'player' => $player->id->value, 'unclaim' => 1];
        $this->assertSame(403, $this->request('/api/event/claim', $unclaim)->code);
        $this->assertSame(
            200,
            $this->request('/api/event/claim', [...$unclaim, 'admin' => $event->secrets->adminSecret])->code,
        );

        $this->assertSame(400, $this->vote($event, $player, $ballot)->code);
    }

    #[Test]
    public function onlyTheAdminCanCloseVoting(): void
    {
        $event = $this->createEvent(2, new BanSettings(2));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        $this->vote($event, array_values($event->players)[0], array_slice($factions, 0, 4));

        $this->assertSame(403, $this->request('/api/event/close', ['event' => $event->id])->code);

        $close = ['event' => $event->id, 'admin' => $event->secrets->adminSecret];
        $this->assertSame(200, $this->request('/api/event/close', $close)->code);
        $ids = array_map(fn (Draft $d) => $d->id, $this->drafts($event));

        foreach ($this->drafts($event) as $draft) {
            $this->assertEqualsCanonicalizing(array_slice($factions, 0, 2), $draft->bannedFactions);
        }

        // closing again doesn't replace the drafts
        $this->request('/api/event/close', $close);
        $this->assertSame($ids, array_map(fn (Draft $d) => $d->id, $this->drafts($event)));
    }

    #[Test]
    public function regeneratingAppliesToAllTablesAndKeepsBans(): void
    {
        $event = $this->createEvent(2, new BanSettings(1));
        $factions = array_map(fn (Faction $f) => $f->name, $event->votableFactions());
        foreach ($event->players as $player) {
            $this->vote($event, $player, array_slice($factions, 0, 3));
        }
        $before = $this->drafts($event);
        $regenerate = [
            'id' => $before[0]->id,
            'admin' => $event->secrets->adminSecret,
            'slices' => 'true',
            'factions' => 'true',
        ];

        for ($i = 0; $i < 10; $i++) {
            $this->assertSame(200, $this->request('/api/regenerate', $regenerate)->code);
            $after = $this->drafts($event);
            $this->assertSame($after[0]->toArray()['slices'], $after[1]->toArray()['slices']);
            $this->assertSame($this->factionNames($after[0]), $this->factionNames($after[1]));
            $this->assertNotContains($factions[0], $this->factionNames($after[0]));
        }
        $this->assertNotSame($before[0]->toArray()['slices'], $after[0]->toArray()['slices']);

        // the other table makes its first pick
        $draft = $after[1];
        $draft->log[] = new Pick($draft->currentPlayerId, PickCategory::POSITION, '0');
        app()->repository->save($draft);
        $this->assertSame(400, $this->request('/api/regenerate', $regenerate)->code);
    }

    #[Test]
    public function itRestoresSessions(): void
    {
        $event = $this->createEvent(1, new BanSettings(1));
        $player = array_values($event->players)[0];
        $secret = $this->claim($event, $player);

        $restore = fn (string $s) => $this->request('/api/event/restore', ['event' => $event->id, 'secret' => $s]);
        $this->assertSame($player->id->value, json_decode($restore($secret)->getBody(), true)['player']);
        $admin = $event->secrets->adminSecret;
        $this->assertSame($admin, json_decode($restore($admin)->getBody(), true)['admin']);
        $this->assertSame(403, $restore('')->code);
    }

    #[Test]
    public function itOnlyLoadsEvents(): void
    {
        foreach (['', 'nope', '../../composer', '20260101_0123456789abcdef'] as $id) {
            $this->assertSame(404, $this->request('/api/event/claim', ['event' => $id, 'player' => 'x'])->code);
        }
        $this->assertInstanceOf(ErrorResponse::class, $this->request('/e/nope', []));
    }

    #[Test]
    public function itShowsThePageWithoutSecrets(): void
    {
        $event = $this->createEvent(2, new BanSettings(1), ['playerNames' => ['</script><b>', 'B', 'C', 'D', 'E', 'F']]);
        $secret = $this->claim($event, array_values($event->players)[0]);
        $html = $this->request('/e/' . $event->id, [])->getBody();

        $this->assertStringContainsString('Find your table', $html);
        $this->assertStringNotContainsString('</script><b>', $html);
        $this->assertStringNotContainsString($event->secrets->adminSecret, $html);
        $this->assertStringNotContainsString($secret, $html);
    }

    #[Test]
    public function theFormCreatesAnEvent(): void
    {
        $post = [
            'num_players' => 6, 'player' => $this->names(6), 'num_slices' => 4, 'num_factions' => 6,
            'num_tables' => 2, 'num_bans' => 1, 'vote_scope' => 'table', 'tie_break' => 'split', 'seed' => 123,
            'tileSets' => ['PoK' => 'on'], 'factionSets' => ['BaseGame' => 'on', 'PoK' => 'on'],
            'min_inf' => 4, 'min_res' => 2.5, 'min_total' => 9, 'max_total' => 13,
        ];
        $handler = new \App\Http\RequestHandlers\HandleGenerateDraftRequest(new HttpRequest([], $post, []));
        $response = json_decode($handler->handle()->getBody(), true);
        $this->eventIds[] = $response['event'];

        $event = app()->events()->load($response['event']);
        $this->assertSame($response['admin'], $event->secrets->adminSecret);
        $this->assertSame(VoteScope::TABLE, $event->bans->scope);
        $this->assertSame(TieBreak::SPLIT, $event->bans->tieBreak);
        $this->assertCount(2, $event->tables);
    }
}
