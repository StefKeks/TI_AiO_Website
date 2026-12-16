<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Draft;
use App\Draft\PlayerId;
use App\Event\Commands\CreateEvent;
use App\Http\HttpResponse;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\AllianceTeamPosition;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/** Players who can do the same as the organiser, but only at their own table */
class TableAdminTest extends TestCase
{
    use CompletesDrafts;

    /** @var array<string> */
    private array $eventIds = [];
    /** @var array<string> */
    private array $draftIds = [];

    #[After]
    public function deleteFiles(): void
    {
        foreach ($this->eventIds as $id) {
            foreach (app()->events()->load($id)->tables as $table) {
                if ($table->isOpen()) {
                    $this->draftIds[] = $table->draftId;
                }
            }
            app()->events()->delete($id);
        }
        foreach ($this->draftIds as $id) {
            app()->repository->delete($id);
            if (app()->games()->exists($id)) {
                app()->games()->delete($id);
            }
        }
        if (file_exists('tmp/test-drafts/history.jsonl')) {
            unlink('tmp/test-drafts/history.jsonl');
        }
    }

    /** @param array<int> $admins numbers of the players that are admins */
    private function createEvent(int $tables, array $admins, ?BanSettings $bans = null, bool $seatInOrder = true, int $players = 6, array $settings = []): Event
    {
        $perTable = intdiv($players, $tables);
        $event = (new CreateEvent(
            DraftSettingsFactory::make([
                'playerNames' => array_map(fn (int $i) => 'Player ' . $i, range(1, $players)),
                'numberOfSlices' => $perTable + 1,
                'numberOfFactions' => $perTable + 3,
                'minimumTwoAlphaBetaWormholes' => false,
                'minimumLegendaryPlanets' => 0,
                ...$settings,
            ]),
            $tables,
            $bans ?? new BanSettings(0),
            $seatInOrder,
            tableAdmins: array_map(fn (int $i) => 'Player ' . $i, $admins),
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

    private function json(HttpResponse $response, int $code = 200): array
    {
        $this->assertSame($code, $response->code, $response->getBody());

        return json_decode($response->getBody(), true);
    }

    private function player(Event $event, int $number): EventPlayer
    {
        return array_values($event->players)[$number - 1];
    }

    private function draftOf(Event $event, int $table): Draft
    {
        return app()->repository->load(app()->events()->load($event->id)->tables[$table - 1]->draftId);
    }

    private function claim(string $draftId, EventPlayer $player): string
    {
        return $this->json($this->request('/api/claim', ['draft' => $draftId, 'player' => $player->id->value]))['secret'];
    }

    private function pickForCurrentPlayer(Draft $draft, string $admin, int $code): void
    {
        $this->json($this->request('/api/pick', [
            'id' => $draft->id,
            'index' => count($draft->log),
            'player' => $draft->currentPlayerId->value,
            'admin' => $admin,
            'category' => 'position',
            'value' => (string) count($draft->log),
        ]), $code);
    }

    #[Test]
    public function adminsCanChangeTheirOwnTableButNoOther(): void
    {
        $event = $this->createEvent(2, [1, 4]);
        $mine = $this->draftOf($event, 1);
        $other = $this->draftOf($event, 2);
        $admin = $this->claim($mine->id, $this->player($event, 1));
        $player = $this->claim($mine->id, $this->player($event, 2));

        $this->assertSame([$this->player($event, 1)->id->value], $mine->toArray()['table_admins']);
        $this->assertSame([$this->player($event, 4)->id->value], $other->toArray()['table_admins']);

        // order of players
        $this->json($this->request('/api/regenerate', ['id' => $mine->id, 'admin' => $player, 'order' => 'true']), 403);
        $this->json($this->request('/api/regenerate', ['id' => $other->id, 'admin' => $admin, 'order' => 'true']), 403);
        $this->json($this->request('/api/regenerate', ['id' => $mine->id, 'admin' => $admin, 'order' => 'true']));

        // picks
        $mine = $this->draftOf($event, 1);
        $this->pickForCurrentPlayer($mine, $player, 403);
        $this->pickForCurrentPlayer($other, $admin, 403);
        $this->pickForCurrentPlayer($mine, $admin, 200);
        $this->pickForCurrentPlayer($other, $event->secrets->adminSecret, 200);
        $this->json($this->request('/api/undo', ['id' => $mine->id, 'admin' => $player]), 403);
        $this->json($this->request('/api/undo', ['id' => $other->id, 'admin' => $admin]), 403);
        $this->assertSame([], $this->json($this->request('/api/undo', ['id' => $mine->id, 'admin' => $admin]))['draft']['draft']['log']);
    }

    #[Test]
    public function onlyTheOrganiserCanChangeWhatAllTablesHaveInCommon(): void
    {
        $event = $this->createEvent(2, [1, 4]);
        $draft = $this->draftOf($event, 1);
        $admin = $this->claim($draft->id, $this->player($event, 1));
        $draft = $this->draftOf($event, 1);

        foreach (['slices', 'factions'] as $option) {
            $response = $this->request('/api/regenerate', ['id' => $draft->id, 'admin' => $admin, $option => 'true', 'order' => 'true']);
            $this->assertStringContainsString('only the organiser', $this->json($response, 403)['error']);
        }
        $this->assertEquals($draft, $this->draftOf($event, 1));
        $this->json($this->request('/api/regenerate', ['id' => $draft->id, 'admin' => $event->secrets->adminSecret, 'slices' => 'true']));

        // there's nobody else to take into account with a single table
        $event = $this->createEvent(1, [1]);
        $draft = $this->draftOf($event, 1);
        $admin = $this->claim($draft->id, $this->player($event, 1));
        $this->json($this->request('/api/regenerate', ['id' => $draft->id, 'admin' => $admin, 'slices' => 'true', 'factions' => 'true']));
        $this->assertNotEquals($draft->slicePool, $this->draftOf($event, 1)->slicePool);
        $this->assertSame([$this->player($event, 1)->id->value], $this->draftOf($event, 1)->secrets->tableAdmins);
    }

    #[Test]
    public function onlyTheOrganiserCanChooseAdmins(): void
    {
        $event = $this->createEvent(2, [1, 4]);
        $draft = $this->draftOf($event, 1);
        $admin = $this->claim($draft->id, $this->player($event, 1));
        $change = fn (int $player, int $isAdmin, array $data, int $code = 200) => $this->json($this->request('/api/table-admin', [
            'player' => $this->player($event, $player)->id->value, 'table_admin' => (string) $isAdmin, ...$data,
        ]), $code);
        $ids = fn (int ...$players) => array_map(fn (int $i) => $this->player($event, $i)->id->value, $players);
        $organiser = $event->secrets->adminSecret;

        $change(2, 1, ['draft' => $draft->id, 'admin' => $admin], 403);
        $change(2, 1, ['event' => $event->id, 'admin' => $admin], 403);
        $change(2, 1, ['event' => $event->id], 403);
        $change(5, 1, ['event' => $event->id, 'admin' => ''], 403);

        // every table keeps at least one, the admin of another table doesn't count
        $this->assertStringContainsString('at least one', $change(1, 0, ['draft' => $draft->id, 'admin' => $organiser], 400)['error']);
        $this->assertSame($ids(1), $this->draftOf($event, 1)->secrets->tableAdmins);

        // it doesn't matter where this is changed
        $this->assertSame($ids(1, 2), $change(2, 1, ['draft' => $draft->id, 'admin' => $organiser])['draft']['table_admins']);
        $this->assertSame($ids(1, 4, 2), app()->events()->load($event->id)->secrets->tableAdmins);
        $players = $change(1, 0, ['event' => $event->id, 'admin' => $organiser])['event']['players'];
        $this->assertSame([false, true, false, true, false, false], array_column($players, 'admin'));
        $this->assertSame($ids(2), $this->draftOf($event, 1)->secrets->tableAdmins);

        // and that works right away
        $this->pickForCurrentPlayer($this->draftOf($event, 1), $admin, 403);

        $change(2, 1, ['draft' => 'nope', 'admin' => $organiser], 404);
        $this->json($this->request('/api/table-admin', ['draft' => $draft->id, 'player' => $ids(4)[0], 'table_admin' => '1']), 403);
        $this->json($this->request('/api/table-admin', ['event' => $event->id, 'player' => 'x', 'table_admin' => '1', 'admin' => $organiser]), 400);
        $this->json($this->request('/api/table-admin', ['event' => $event->id, 'table_admin' => '1', 'admin' => $organiser]), 400);
    }

    #[Test]
    public function adminsCanReleaseNames(): void
    {
        $event = $this->createEvent(2, [1, 4], new BanSettings(1));
        $secrets = [];
        foreach (range(1, 6) as $i) {
            $secrets[$i] = $this->json($this->request('/api/event/claim', ['event' => $event->id, 'player' => $this->player($event, $i)->id->value]))['secret'];
        }
        $release = fn (int $player, int $by, int $code) => $this->json($this->request('/api/event/claim', [
            'event' => $event->id, 'player' => $this->player($event, $player)->id->value, 'unclaim' => 1, 'secret' => $secrets[$by], 'admin' => $secrets[$by],
        ]), $code);

        $release(1, 2, 403);
        $release(5, 1, 403);
        $release(2, 1, 200);
        $release(1, 1, 200);
        // the rights belong to the name, not to whoever had claimed it before
        $release(3, 1, 403);
    }

    #[Test]
    public function notEveryoneCanReleaseTheNameOfAnAdmin(): void
    {
        $event = $this->createEvent(1, [1]);
        $draft = $this->draftOf($event, 1);
        $admin = $this->claim($draft->id, $this->player($event, 1));
        $player = $this->claim($draft->id, $this->player($event, 2));
        $release = fn (int $number, array $data, int $code) => $this->json($this->request('/api/claim', [
            'draft' => $draft->id, 'player' => $this->player($event, $number)->id->value, 'unclaim' => 1, ...$data,
        ]), $code);

        $release(1, [], 403);
        $release(1, ['secret' => $player, 'admin' => $player], 403);
        $release(2, ['admin' => $admin], 200);
        $release(1, ['secret' => $admin], 200);
    }

    #[Test]
    public function adminsCanCloseTheVoteOfTheirOwnTable(): void
    {
        $event = $this->createEvent(2, [1, 4], new BanSettings(1, VoteScope::TABLE));
        $admin = $this->json($this->request('/api/event/claim', ['event' => $event->id, 'player' => $this->player($event, 1)->id->value]))['secret'];
        $close = fn (Event $event, string $table, string $admin, int $code) => $this->json($this->request('/api/event/close', ['event' => $event->id, 'table' => $table, 'admin' => $admin]), $code);

        $close($event, '2', $admin, 403);
        $close($event, '', $admin, 403);
        $close($event, '1', $admin, 200);
        $tables = app()->events()->load($event->id)->tables;
        $this->assertSame([true, false], array_map(fn (EventTable $t) => $t->isOpen(), $tables));
        $close($event, '', $event->secrets->adminSecret, 200);
        $this->assertTrue(app()->events()->load($event->id)->tables[1]->isOpen());

        // admins keep their rights in the draft
        $draft = $this->draftOf($event, 1);
        $this->assertSame([$this->player($event, 1)->id->value], $draft->secrets->tableAdmins);
        $this->pickForCurrentPlayer($draft, $admin, 200);

        // all tables vote together
        $event = $this->createEvent(2, [1, 4], new BanSettings(1));
        $admin = $this->json($this->request('/api/event/claim', ['event' => $event->id, 'player' => $this->player($event, 1)->id->value]))['secret'];
        $this->assertStringContainsString('only the organiser', $close($event, '1', $admin, 403)['error']);

        $event = $this->createEvent(1, [1], new BanSettings(1));
        $admin = $this->json($this->request('/api/event/claim', ['event' => $event->id, 'player' => $this->player($event, 1)->id->value]))['secret'];
        $close($event, '1', $admin, 200);
    }

    public static function seatings(): iterable
    {
        yield 'One per table' => [4, 24, [1, 2, 3, 4], false];
        yield 'More than one per table' => [3, 18, [1, 2, 3, 4, 5, 6, 7], false];
        yield 'Everyone' => [2, 12, range(1, 12), false];
        yield 'One per table, preset teams' => [3, 12, [1, 3, 5], true];
        yield 'Some teams with two admins' => [2, 12, [1, 2, 3, 4], true];
    }

    #[Test]
    #[DataProvider('seatings')]
    public function everyTableGetsAnAdmin(int $tables, int $players, array $admins, bool $presetTeams): void
    {
        for ($i = 0; $i < 10; $i++) {
            $event = $this->createEvent($tables, $admins, new BanSettings(1), false, $players, $presetTeams ? [
                'allianceMode' => true,
                'allianceTeamMode' => AllianceTeamMode::PRESET,
                'allianceTeamPosition' => AllianceTeamPosition::NONE,
                'allianceForceDoublePicks' => false,
            ] : []);

            $names = array_map(fn (EventPlayer $p) => $p->name, array_values($event->players));
            sort($names, SORT_NATURAL);
            $this->assertSame(array_map(fn (int $n) => 'Player ' . $n, range(1, $players)), $names);
            $this->assertCount(count($admins), $event->secrets->tableAdmins);

            foreach ($event->tables as $table) {
                $here = $event->playersAt($table);
                $this->assertCount(intdiv($players, $tables), $here);
                $this->assertNotEmpty(array_filter($here, fn (EventPlayer $p) => $event->secrets->isTableAdmin($p->id)));
                foreach ($presetTeams ? array_chunk($here, 2) : [] as [$a, $b]) {
                    $this->assertSame((int) substr($a->name, 7) + 1, (int) substr($b->name, 7), 'teams stay together');
                }
            }
        }
    }

    #[Test]
    public function thereHaveToBeEnoughAdmins(): void
    {
        $errors = [];
        foreach ([[[1], false, []], [[1, 2], true, []], [[1, 2], false, ['allianceMode' => true, 'allianceTeamMode' => AllianceTeamMode::PRESET, 'allianceTeamPosition' => AllianceTeamPosition::NONE]]] as [$admins, $inOrder, $settings]) {
            try {
                $this->createEvent(2, $admins, null, $inOrder, 8, $settings);
            } catch (EventException $e) {
                $errors[] = $e->getMessage();
            }
        }

        $this->assertSame([
            'Choose at least 2 admins, so that every table gets one',
            'Choose at least one admin for table 2',
            'Choose at least 2 admins from different teams, so that every table gets one',
        ], $errors);
    }

    #[Test]
    public function adminsCanBeChosenInTheSetup(): void
    {
        $form = [
            'num_players' => '3', 'player' => ['Amy', ' Ben ', 'Cat'], 'game_name' => 'Test', 'num_slices' => '4', 'num_factions' => '4',
            'tileSets' => ['PoK' => 'on'], 'factionSets' => ['BaseGame' => 'on'], 'max_total' => '13', 'choose_admins' => 'on', 'table_admins' => ['1', '2', '7', 'x'],
        ];

        $id = $this->json($this->request('/api/generate', $form))['id'];
        $this->draftIds[] = $id;
        $draft = app()->repository->load($id);
        $this->assertSame(['Ben', 'Cat'], $this->adminNames($draft));

        // nobody is an admin unless you want to
        $id = $this->json($this->request('/api/generate', [...$form, 'choose_admins' => '']))['id'];
        $this->draftIds[] = $id;
        $this->assertArrayNotHasKey('table_admins', app()->repository->load($id)->toArray());

        foreach ([[], ['7'], 'x'] as $nobody) {
            $response = $this->request('/api/generate', [...$form, 'table_admins' => $nobody]);
            $this->assertStringContainsString('at least one admin', $this->json($response, 400)['error']);
        }
        $response = $this->request('/api/generate', [...$form, 'num_tables' => '1', 'num_bans' => '1', 'table_admins' => []]);
        $this->assertStringContainsString('at least one admin', $this->json($response, 400)['error']);

        $this->eventIds[] = $this->json($this->request('/api/generate', [...$form, 'num_bans' => '1']))['event'];
        $event = app()->events()->load($this->eventIds[0]);
        $this->assertSame([false, true, true], array_column($event->toPublicArray()['players'], 'admin'));
    }

    /** @return array<string> */
    private function adminNames(Draft $draft): array
    {
        $names = array_map(fn (string $id) => $draft->playerById(PlayerId::fromString($id))->name, $draft->secrets->tableAdmins);
        sort($names);

        return $names;
    }

    #[Test]
    public function adminsLogInAsThemselves(): void
    {
        $event = $this->createEvent(1, [1], new BanSettings(1));
        $player = $this->player($event, 1);
        $secret = $this->json($this->request('/api/event/claim', ['event' => $event->id, 'player' => $player->id->value]))['secret'];

        $session = $this->json($this->request('/api/event/restore', ['event' => $event->id, 'secret' => $secret]));
        $this->assertSame([$player->id->value, $secret], [$session['player'], $session['secret']]);
        $this->assertArrayNotHasKey('admin', $session);

        $this->json($this->request('/api/event/close', ['event' => $event->id, 'admin' => $event->secrets->adminSecret]));
        $session = $this->json($this->request('/api/restore', ['draft' => $this->draftOf($event, 1)->id, 'secret' => $secret]));
        $this->assertSame(['player' => $player->id->value, 'secret' => $secret, 'success' => true], $session);
    }

    #[Test]
    public function adminsCanStartTheGameOver(): void
    {
        $event = $this->createEvent(2, [1, 4]);
        $draft = $this->draftOf($event, 1);
        $admin = $this->claim($draft->id, $this->player($event, 1));
        $player = $this->claim($draft->id, $this->player($event, 2));
        $otherAdmin = $this->claim($this->draftOf($event, 2)->id, $this->player($event, 4));
        $draft = app()->repository->load($draft->id);
        $this->completeDraft($draft);
        app()->repository->save($draft);

        $log = $this->json($this->request('/api/game/' . $draft->id . '/start', ['secret' => $admin, 'admin' => $admin, 'target' => '10']))['log'];
        $this->assertSame([], $log);
        $this->json($this->request('/api/game/' . $draft->id . '/action', ['secret' => $admin, 'admin' => $admin, 'type' => 'reveal', 'objective' => 'erect_a_monument']));
        $log = $this->json($this->request('/api/game/' . $draft->id, []))['log'];
        $this->assertSame('Player 1', end($log)['by']);

        $this->json($this->request('/api/game/' . $draft->id . '/delete', ['secret' => $player, 'admin' => $player]), 403);
        $this->json($this->request('/api/game/' . $draft->id . '/delete', ['secret' => $otherAdmin, 'admin' => $otherAdmin]), 403);
        $this->assertFalse($this->json($this->request('/api/game/' . $draft->id . '/delete', ['secret' => $admin, 'admin' => $admin]))['started']);
    }
}