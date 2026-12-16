<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Draft;
use App\Event\Commands\CreateEvent;
use App\Http\HttpResponse;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\Faction;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * The different ways to ban factions, and moving players between tables before anything starts
 */
class BanModesAndSeatingTest extends TestCase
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

    /** @param array<string> $admins */
    private function createEvent(
        BanSettings $bans,
        int $tables = 1,
        int $players = 6,
        bool $arrange = false,
        array $settings = [],
        array $admins = [],
        array $proposed = [],
    ): Event {
        $perTable = intdiv($players, $tables);
        $event = (new CreateEvent(
            DraftSettingsFactory::make([
                'playerNames' => array_map(fn (int $i) => 'Player ' . $i, range(1, $players)),
                'numberOfSlices' => $perTable + 1,
                'numberOfFactions' => $perTable + 2 + $bans->maximumBans($bans->scope == VoteScope::SHARED ? $players : $perTable),
                'minimumTwoAlphaBetaWormholes' => false,
                'minimumLegendaryPlanets' => 0,
                'presetDraftOrder' => true,
                ...$settings,
            ]),
            $tables,
            $bans,
            true,
            null,
            $proposed,
            $admins,
            $arrange,
        ))->handle();
        $this->eventIds[] = $event->id;

        return $event;
    }

    private function post(string $route, Event $event, array $data): HttpResponse
    {
        $_POST = ['event' => $event->id, ...$data];

        try {
            return app()->handlerForRequest($route)->handle();
        } finally {
            $_POST = [];
        }
    }

    private function reload(Event $event): Event
    {
        return app()->events()->load($event->id);
    }

    private function player(Event $event, int $number): EventPlayer
    {
        foreach ($this->reload($event)->players as $player) {
            if ($player->name == 'Player ' . $number) {
                return $player;
            }
        }
        $this->fail('No such player');
    }

    private function secretOf(Event $event, int $number): string
    {
        $player = $this->player($event, $number);
        $existing = $this->reload($event)->secrets->secretById($player->id);

        return $existing ?? json_decode(
            $this->post('/api/event/claim', $event, ['player' => $player->id->value])->getBody(),
            true,
        )['secret'];
    }

    private function ban(Event $event, int $number, array $data): HttpResponse
    {
        return $this->post('/api/event/vote', $event, [
            'player' => $this->player($event, $number)->id->value,
            'secret' => $this->secretOf($event, $number),
            ...$data,
        ]);
    }

    /** @return array<string> */
    private function pool(Event $event): array
    {
        return array_map(fn (Faction $f) => $f->name, $event->votableFactions());
    }

    private function draftAt(Event $event, int $table): Draft
    {
        return app()->repository->load($this->reload($event)->tables[$table - 1]->draftId);
    }

    /** @return array<string> */
    private function namesAt(Event $event, int $table): array
    {
        $event = $this->reload($event);

        return array_map(fn (EventPlayer $p) => $p->name, $event->playersAt($event->tables[$table - 1]));
    }

    #[Test]
    public function playersCanBanInTurns(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::TURNS), players: 3);
        $pool = $this->pool($event);
        $this->assertCount(8, $pool);
        $this->assertSame([$this->player($event, 1)->id->value], $event->currentBanners());

        // not their turn
        $this->assertSame(400, $this->ban($event, 2, ['ballot' => [$pool[0]]])->code);
        $this->assertSame(200, $this->ban($event, 1, ['ballot' => [$pool[0]]])->code);
        $this->assertSame(400, $this->ban($event, 1, ['ballot' => [$pool[1]]])->code);

        // everyone can see it, so nobody bans it again
        $public = $this->reload($event)->toPublicArray();
        $this->assertSame([$pool[0]], array_column($public['players'], 'bans', 'name')['Player 1']);
        $this->assertSame([$this->player($event, 2)->id->value], $public['turns']);
        $response = $this->ban($event, 2, ['ballot' => [$pool[0]]]);
        $this->assertSame(400, $response->code);
        $this->assertStringContainsString('already banned', $response->getBody());

        $this->assertSame(200, $this->ban($event, 2, ['pass' => '1'])->code);
        $this->assertSame(200, $this->ban($event, 3, ['ballot' => [$pool[4]]])->code);

        $draft = $this->draftAt($event, 1);
        $this->assertSame([$pool[0], $pool[4]], $draft->bannedFactions);
        $this->assertCount(6, $draft->factionPool);
        $this->assertSame([], $this->reload($event)->currentBanners());
    }

    #[Test]
    public function adminsCanBanForSomeoneElseInTurns(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::TURNS), players: 3, admins: ['Player 3'], proposed: ['total_war']);
        $pool = $this->pool($event);
        $first = ['player' => $this->player($event, 1)->id->value, 'ballot' => [$pool[2]]];

        $this->assertSame(403, $this->post('/api/event/vote', $event, [...$first, 'admin' => $this->secretOf($event, 2)])->code);
        $this->assertSame(200, $this->post('/api/event/vote', $event, [...$first, 'admin' => $this->secretOf($event, 3)])->code);
        // they can't vote on galactic events for someone else
        $this->assertSame([], $this->reload($event)->ballots);

        $this->assertSame(200, $this->ban($event, 2, ['ballot' => [$pool[3]], 'galactic_events' => ['total_war' => 'accept']])->code);
        // the ban is public, the vote isn't
        $this->assertSame([], $this->reload($event)->ballots[0]['ranking']);
        $skip = ['player' => $this->player($event, 3)->id->value, 'pass' => '1', 'admin' => $event->secrets->adminSecret];
        $this->assertSame(200, $this->post('/api/event/vote', $event, $skip)->code);

        $this->assertSame([$pool[2], $pool[3]], $this->draftAt($event, 1)->bannedFactions);
        $this->assertSame(['total_war'], $this->draftAt($event, 1)->settings->galacticEvents);
    }

    #[Test]
    public function tablesCanBanInTurnsSeparately(): void
    {
        $event = $this->createEvent(new BanSettings(1, VoteScope::TABLE, mode: BanMode::TURNS), tables: 2);
        $pool = $this->pool($event);
        $this->assertSame([$this->player($event, 1)->id->value, $this->player($event, 4)->id->value], $event->currentBanners());

        foreach ([1, 2, 3] as $i) {
            $this->assertSame(200, $this->ban($event, $i, ['ballot' => [$pool[$i]]])->code);
        }
        // the first table doesn't wait, and its bans don't matter for the second one
        $this->assertTrue($this->reload($event)->tables[0]->isOpen());
        $this->assertSame([$this->player($event, 4)->id->value], $this->reload($event)->currentBanners());
        foreach ([4, 5, 6] as $i) {
            $this->assertSame(200, $this->ban($event, $i, ['ballot' => [$pool[$i - 3]]])->code);
        }
        $this->assertSame($this->draftAt($event, 1)->bannedFactions, $this->draftAt($event, 2)->bannedFactions);
    }

    #[Test]
    public function bansInTurnsCanCountForAllTables(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::TURNS), tables: 2);
        $pool = $this->pool($event);
        for ($i = 1; $i <= 6; $i++) {
            $this->assertFalse($this->reload($event)->tables[0]->isOpen());
            $this->assertSame([$this->player($event, $i)->id->value], $this->reload($event)->currentBanners());
            $this->assertSame(200, $this->ban($event, $i, ['ballot' => [$pool[$i]]])->code);
        }
        foreach ([1, 2] as $table) {
            $this->assertEqualsCanonicalizing(array_slice($pool, 1, 6), $this->draftAt($event, $table)->bannedFactions);
            $this->assertCount(5, $this->draftAt($event, $table)->factionPool);
        }
    }

    #[Test]
    public function playersCanBanInSecret(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::SECRET), players: 4);
        $pool = $this->pool($event);

        // any order, and two players don't know that they ban the same faction
        foreach ([3 => 0, 1 => 5, 4 => 0] as $number => $faction) {
            $response = $this->ban($event, $number, ['ballot' => [$pool[$faction]]]);
            $this->assertSame(200, $response->code);
            $this->assertStringNotContainsString($pool[$faction], $response->getBody());
        }
        $this->assertSame(200, $this->ban($event, 2, ['pass' => '1'])->code);

        $draft = $this->draftAt($event, 1);
        $this->assertEqualsCanonicalizing([$pool[0], $pool[5]], $draft->bannedFactions);
        $this->assertCount(8, $draft->factionPool);
        foreach ($this->reload($event)->players as $player) {
            $this->assertSame([], $player->bans);
        }
    }

    #[Test]
    public function adminsCantBanForOthersInSecret(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::SECRET), players: 3);
        $vote = ['player' => $this->player($event, 1)->id->value, 'ballot' => [$this->pool($event)[0]], 'admin' => $event->secrets->adminSecret];

        $this->assertSame(403, $this->post('/api/event/vote', $event, $vote)->code);
    }

    #[Test]
    public function everyoneCanHaveSeveralBans(): void
    {
        $event = $this->createEvent(new BanSettings(2, mode: BanMode::TURNS), players: 3);
        $pool = $this->pool($event);
        $this->assertCount(11, $pool);

        $this->assertSame(400, $this->ban($event, 1, ['ballot' => [$pool[0]]])->code);
        $this->assertSame(200, $this->ban($event, 1, ['ballot' => [$pool[0], $pool[1]]])->code);
        $this->assertSame(400, $this->ban($event, 2, ['ballot' => [$pool[2], $pool[1]]])->code);
        $this->assertSame(200, $this->post('/api/event/close', $event, ['admin' => $event->secrets->adminSecret])->code);
        $this->assertSame([$pool[0], $pool[1]], $this->draftAt($event, 1)->bannedFactions);
    }

    #[Test]
    public function aVoteCantBeSkipped(): void
    {
        foreach ([BanMode::VOTE, BanMode::WEIGHTED] as $mode) {
            $event = $this->createEvent(new BanSettings(1, mode: $mode), players: 3);
            $this->assertSame(400, $this->ban($event, 1, ['pass' => '1'])->code);
        }
    }

    #[Test]
    public function votesCanBeWeighted(): void
    {
        // B is never the first choice, but gets the most points: 5 + 5 + 5
        $ballots = [['A', 'B', 'C'], ['D', 'B', 'C'], ['A', 'B', 'D']];
        $this->assertSame(['A'], (new BanTally($ballots, 1))->result()->banned);

        $result = (new BanTally($ballots, 1, true))->result();
        $this->assertSame(['B'], $result->banned);
        $this->assertSame(['faction' => 'B', 'votes' => 15, 'backups' => 3], $result->tally[0]);
        $this->assertSame(['faction' => 'A', 'votes' => 14, 'backups' => 2], $result->tally[1]);

        // the same number of points: 3 + 3 + 3 against 5 + 4 doesn't exist, so 7 + 3 against 5 + 5
        $tie = (new BanTally([['A', 'B', 'C'], ['D', 'B', 'A']], 1, true))->result();
        $this->assertEqualsCanonicalizing(['A', 'B'], $tie->tied);
        $this->assertSame(['A'], $tie->banned);
        $this->assertSame(BanResult::DECIDED_BY_RANKING, $tie->decidedBy);
    }

    #[Test]
    public function theWeightedVoteIsUsed(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::WEIGHTED), players: 3);
        [$a, $b, $c, $d] = $this->pool($event);
        foreach ([[$a, $b, $c], [$d, $b, $c], [$a, $b, $d]] as $i => $ballot) {
            $this->assertSame(200, $this->ban($event, $i + 1, ['ballot' => $ballot])->code);
        }
        $this->assertSame([$b], $this->draftAt($event, 1)->bannedFactions);
    }

    #[Test]
    public function tooManyOwnBansAreRefused(): void
    {
        $this->expectExceptionMessage('if 10 are drawn and 6 of them banned, only 4 are left for 6 players');
        $this->createEvent(new BanSettings(1, mode: BanMode::TURNS), settings: ['numberOfFactions' => 10]);
    }

    /** @return iterable<array{BanMode}> */
    public static function modes(): iterable
    {
        foreach (BanMode::cases() as $mode) {
            yield $mode->value => [$mode];
        }
    }

    #[Test]
    #[DataProvider('modes')]
    public function theFormCanChooseHowToBan(BanMode $mode): void
    {
        $post = [
            'num_players' => 3, 'player' => ['A', 'B', 'C'], 'num_slices' => 4, 'num_factions' => 9, 'num_bans' => 1,
            'tileSets' => ['PoK' => 'on'], 'factionSets' => ['BaseGame' => 'on', 'PoK' => 'on'],
            'min_inf' => 4, 'min_res' => 2.5, 'min_total' => 9, 'max_total' => 13,
        ];
        $generate = function (array $more) use ($post): array {
            $_POST = [...$post, ...$more];
            $response = json_decode(app()->handlerForRequest('/api/generate')->handle()->getBody(), true);
            $_POST = [];

            return $response;
        };

        $this->eventIds[] = $id = $generate(['ban_mode' => $mode->value])['event'];
        $this->assertSame($mode, app()->events()->load($id)->bans->mode);

        $draft = $generate(['ban_mode' => 'none']);
        $this->assertArrayNotHasKey('event', $draft);
        app()->repository->delete($draft['id']);
    }

    // ---- moving players ----

    private function swap(Event $event, int $player, int $other, string $secret): HttpResponse
    {
        return $this->post('/api/event/swap', $event, [
            'player' => $this->player($event, $player)->id->value,
            'table' => (string) $this->player($event, $player)->table,
            'other' => $this->player($event, $other)->id->value,
            'other_table' => (string) $this->player($event, $other)->table,
            'admin' => $secret,
        ]);
    }

    #[Test]
    public function playersCanBeMovedUntilTablesAreLockedIn(): void
    {
        $event = $this->createEvent(new BanSettings(0), tables: 2, arrange: true);
        $admin = $event->secrets->adminSecret;
        $this->assertTrue($event->isSeating());
        $this->assertFalse($event->tables[0]->isOpen());
        $secret = $this->secretOf($event, 1);

        $this->assertSame(403, $this->swap($event, 1, 5, $secret)->code);
        $this->assertSame(200, $this->swap($event, 1, 5, $admin)->code);
        $this->assertSame(['Player 2', 'Player 3', 'Player 5'], $this->namesAt($event, 1));
        $this->assertSame(['Player 1', 'Player 4', 'Player 6'], $this->namesAt($event, 2));
        $this->assertSame(400, $this->swap($event, 2, 3, $admin)->code);

        // someone else had an older page
        $old = $this->post('/api/event/swap', $event, [
            'player' => $this->player($event, 1)->id->value, 'table' => '1',
            'other' => $this->player($event, 5)->id->value, 'other_table' => '2', 'admin' => $admin,
        ]);
        $this->assertSame(400, $old->code);

        $this->assertSame(403, $this->post('/api/event/lock', $event, ['locked' => '1', 'admin' => $secret])->code);
        $this->assertSame(200, $this->post('/api/event/lock', $event, ['locked' => '1', 'admin' => $admin])->code);
        $this->assertSame(['Player 2', 'Player 3', 'Player 5'], $this->draftAt($event, 1)->settings->playerNames);
        $this->assertSame(['Player 1', 'Player 4', 'Player 6'], $this->draftAt($event, 2)->settings->playerNames);
        // whoever had claimed their name is still recognised
        $this->assertSame($secret, $this->draftAt($event, 2)->secrets->secretById($this->player($event, 1)->id));

        $this->assertSame(400, $this->swap($event, 1, 5, $admin)->code);
        $this->assertSame(400, $this->post('/api/event/lock', $event, ['locked' => '0', 'admin' => $admin])->code);
    }

    #[Test]
    public function everyAdminLocksInTheirOwnTable(): void
    {
        $event = $this->createEvent(new BanSettings(1), tables: 2, arrange: true, admins: ['Player 1', 'Player 4']);
        [$one, $four] = [$this->secretOf($event, 1), $this->secretOf($event, 4)];
        $lock = fn (int $table, string $secret, string $locked = '1') => $this->post(
            '/api/event/lock',
            $event,
            ['table' => (string) $table, 'locked' => $locked, 'admin' => $secret],
        )->code;

        $this->assertSame(403, $lock(2, $one));
        $this->assertSame(200, $this->swap($event, 2, 5, $one)->code);
        $this->assertSame(200, $lock(1, $one));
        $this->assertSame(400, $this->swap($event, 2, 5, $four)->code);
        $this->assertSame(200, $lock(1, $one, '0'));
        $this->assertSame(200, $this->swap($event, 2, 5, $four)->code);
        $this->assertSame(200, $lock(1, $one));

        // nothing starts before the last table
        $ballot = array_slice($this->pool($event), 0, 3);
        $this->assertSame(400, $this->ban($event, 1, ['ballot' => $ballot])->code);
        $this->assertSame(400, $this->post('/api/event/close', $event, ['admin' => $event->secrets->adminSecret])->code);
        $this->assertTrue($this->reload($event)->isSeating());
        $this->assertSame(200, $lock(2, $four));
        $this->assertFalse($this->reload($event)->isSeating());
        $this->assertFalse($this->reload($event)->tables[0]->isOpen());
        $this->assertSame(200, $this->ban($event, 1, ['ballot' => $ballot])->code);
    }

    #[Test]
    public function everyTableKeepsAnAdmin(): void
    {
        $event = $this->createEvent(new BanSettings(0), tables: 2, arrange: true, admins: ['Player 1', 'Player 4']);
        $admin = $event->secrets->adminSecret;

        $response = $this->swap($event, 1, 5, $admin);
        $this->assertSame(400, $response->code);
        $this->assertStringContainsString('Table 1 would be left without an admin', $response->getBody());
        $this->assertContains('Player 1', $this->namesAt($event, 1));
        $this->assertSame(200, $this->swap($event, 1, 4, $admin)->code);
        $this->assertContains('Player 1', $this->namesAt($event, 2));
    }

    #[Test]
    public function presetTeamsMoveTogether(): void
    {
        $event = $this->createEvent(new BanSettings(0), tables: 2, players: 8, arrange: true, settings: [
            'allianceMode' => true,
            'allianceTeamMode' => AllianceTeamMode::PRESET,
        ]);
        $this->assertSame(200, $this->swap($event, 2, 7, $event->secrets->adminSecret)->code);
        $this->assertSame(['Player 3', 'Player 4', 'Player 7', 'Player 8'], $this->namesAt($event, 1));
        $this->assertSame(['Player 1', 'Player 2', 'Player 5', 'Player 6'], $this->namesAt($event, 2));

        $this->post('/api/event/lock', $event, ['locked' => '1', 'admin' => $event->secrets->adminSecret]);
        foreach ([1, 2] as $table) {
            $teams = [];
            foreach ($this->draftAt($event, $table)->players as $player) {
                $teams[$player->team][] = intdiv((int) explode(' ', $player->name)[1] - 1, 2);
            }
            foreach ($teams as $team) {
                $this->assertCount(2, $team);
                $this->assertSame($team[0], $team[1]);
            }
        }
    }

    #[Test]
    public function aSingleTableStartsRightAway(): void
    {
        $event = $this->createEvent(new BanSettings(1), arrange: true);

        $this->assertFalse($event->isSeating());
    }

    #[Test]
    public function eventsFromBeforeStillWork(): void
    {
        $event = $this->createEvent(new BanSettings(1), tables: 2);
        $data = json_decode($event->toFileContent(), true);
        unset($data['ban_order'], $data['bans']['mode']);
        foreach ($data['tables'] as &$table) {
            unset($table['locked']);
        }
        foreach ($data['players'] as &$player) {
            unset($player['bans']);
        }
        unset($table, $player);

        $old = Event::fromJson($data);
        $this->assertSame(BanMode::VOTE, $old->bans->mode);
        $this->assertFalse($old->isSeating());
        $this->assertSame([], $old->currentBanners());
        $this->assertEquals($event->toPublicArray(), $old->toPublicArray());
    }

    #[Test]
    public function theOverviewShowsWhatHappensBeforeTheDraft(): void
    {
        $event = $this->createEvent(new BanSettings(1, mode: BanMode::TURNS), tables: 2, arrange: true);
        $states = fn () => array_column((new EventOverview($this->reload($event)))->toArray()['tables'], 'state');
        $admin = ['admin' => $event->secrets->adminSecret];

        $this->assertSame(['seating', 'seating'], $states());
        $this->post('/api/event/lock', $event, [...$admin, 'table' => '2']);
        $this->assertSame(['seating', 'locked'], $states());
        $this->post('/api/event/lock', $event, $admin);
        $this->assertSame(['banning', 'banning'], $states());

        $pool = $this->pool($event);
        $this->ban($event, 1, ['ballot' => [$pool[0]]]);
        $table = (new EventOverview($this->reload($event)))->toArray()['tables'][0];
        $this->assertSame([$pool[0]], $table['players'][0]['bans']);
        $this->assertTrue($table['players'][1]['current']);
    }
}