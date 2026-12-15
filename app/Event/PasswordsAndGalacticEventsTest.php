<?php

declare(strict_types=1);

namespace App\Event;

use App\Http\HttpResponse;
use App\Testing\TestCase;
use App\TwilightImperium\Edition;
use App\TwilightImperium\Faction;
use App\TwilightImperium\GalacticEvent;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

class PasswordsAndGalacticEventsTest extends TestCase
{
    /** @var array<string> */
    private array $draftIds = [];
    /** @var array<string> */
    private array $eventIds = [];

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
        }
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

    private function generate(array $data): array
    {
        $response = $this->request('/api/generate', [
            'num_players' => 6, 'player' => ['Amy', 'Ben', '123', 'Dan', 'Eve', 'Fay'],
            'num_slices' => 7, 'num_factions' => 9, 'seed' => 5,
            'tileSets' => ['PoK' => 'on'], 'factionSets' => ['BaseGame' => 'on', 'PoK' => 'on'],
            'min_inf' => 4, 'min_res' => 2.5, 'min_total' => 9, 'max_total' => 13,
            ...$data,
        ]);
        $this->assertSame(200, $response->code, $response->getBody());
        $result = json_decode($response->getBody(), true);
        isset($result['event']) ? $this->eventIds[] = $result['event'] : $this->draftIds[] = $result['id'];

        return $result;
    }

    private function playerId(array $players, string $name): string
    {
        foreach ($players as $player) {
            if ($player->name === $name) {
                return $player->id->value;
            }
        }
        $this->fail('No player named ' . $name);
    }

    #[Test]
    public function draftsCanHavePasswords(): void
    {
        $result = $this->generate([
            'player_password' => ['apple', '', ' pear ', '', '', ''],
            'admin_password' => 'boss',
        ]);
        $this->assertSame('boss', $result['admin']);

        $draft = app()->repository->load($result['id']);
        $this->assertStringNotContainsString('apple', json_encode($draft->toArray()));
        $amy = $this->playerId($draft->players, 'Amy');
        $this->assertContains($amy, $draft->toArray()['locked_players']);
        $this->assertCount(2, $draft->toArray()['locked_players']);

        $claim = fn (string $name, array $extra = []) => $this->request('/api/claim', [
            'draft' => $result['id'], 'player' => $this->playerId($draft->players, $name), ...$extra,
        ]);

        $this->assertSame(403, $claim('Amy')->code);
        $this->assertSame(403, $claim('Amy', ['password' => 'pear'])->code);
        $first = $claim('Amy', ['password' => 'apple']);
        $this->assertSame(200, $first->code);
        $secret = json_decode($first->getBody(), true)['secret'];

        // logging in on a second device doesn't log out the first one
        $this->assertSame($secret, json_decode($claim('Amy', ['password' => 'apple'])->getBody(), true)['secret']);

        // a numeric name, and spaces around the password
        $this->assertSame(200, $claim('123', ['password' => 'pear'])->code);

        // without a password nothing changes
        $this->assertSame(200, $claim('Ben')->code);
        $this->assertSame(400, $claim('Ben')->code);

        // only Amy and the admin can release her name
        $this->assertSame(403, $claim('Amy', ['unclaim' => 1])->code);
        $this->assertSame(200, $claim('Amy', ['unclaim' => 1, 'admin' => 'boss'])->code);
        $this->assertSame(403, $claim('Amy')->code);
    }

    #[Test]
    public function passwordsWorkDuringTheVoteAndAtTheTable(): void
    {
        $result = $this->generate([
            'num_tables' => 2, 'num_bans' => 1, 'num_slices' => 4, 'num_factions' => 6, 'seat_in_order' => 'on',
            'player_password' => ['apple', '', '', '', '', 'plum'],
        ]);
        $event = app()->events()->load($result['event']);
        $this->assertStringNotContainsString('apple', json_encode($event->toPublicArray()));

        $amy = ['event' => $event->id, 'player' => $this->playerId($event->players, 'Amy')];
        $this->assertSame(403, $this->request('/api/event/claim', $amy)->code);
        $response = $this->request('/api/event/claim', [...$amy, 'password' => 'apple']);
        $secret = json_decode($response->getBody(), true)['secret'];
        $again = $this->request('/api/event/claim', [...$amy, 'password' => 'apple']);
        $this->assertSame($secret, json_decode($again->getBody(), true)['secret']);

        $this->request('/api/event/close', ['event' => $event->id, 'admin' => $result['admin']]);
        $tables = app()->events()->load($event->id)->tables;

        $first = app()->repository->load($tables[0]->draftId);
        $this->assertSame([$amy['player'] => 'apple'], $first->secrets->playerPasswords);
        $this->assertSame($secret, $first->secrets->playerSecrets[$amy['player']]);

        $second = app()->repository->load($tables[1]->draftId);
        $fay = ['draft' => $second->id, 'player' => $this->playerId($second->players, 'Fay')];
        $this->assertSame(403, $this->request('/api/claim', $fay)->code);
        $this->assertSame(200, $this->request('/api/claim', [...$fay, 'password' => 'plum'])->code);
    }

    #[Test]
    public function thereAreTwentyGalacticEvents(): void
    {
        $this->assertCount(20, GalacticEvent::all());
        foreach (GalacticEvent::all() as $id => $event) {
            $this->assertSame($id, $event->id);
            $this->assertNotEmpty($event->effect);
            $this->assertContains($event->complexity, [1, 2, 3]);
        }
    }

    #[Test]
    public function itOnlyDrawsAcceptedEvents(): void
    {
        $accepted = ['total_war', 'hidden_agenda', 'minor_factions'];

        $drawn = [];
        for ($seed = 1; $seed <= 50; $seed++) {
            $result = GalacticEvent::draw($accepted, 1, $seed);
            $this->assertCount(1, $result);
            $this->assertSame($result, GalacticEvent::draw($accepted, 1, $seed));
            $drawn[] = $result[0];
        }
        $this->assertEqualsCanonicalizing($accepted, array_values(array_unique($drawn)));

        $this->assertCount(3, GalacticEvent::draw($accepted, 10, 1));
        $this->assertSame([], GalacticEvent::draw($accepted, -1, 1));
        $this->assertSame([], GalacticEvent::draw([], 1, 1));
    }

    #[Test]
    public function forcedEventsAreUsedInOrdinaryDrafts(): void
    {
        $result = $this->generate(['galactic_events' => ['total_war' => 'forced', 'nonsense' => 'forced']]);

        $this->assertSame(['total_war'], app()->repository->load($result['id'])->settings->galacticEvents);
        $this->assertStringContainsString('Total War', $this->request('/d/' . $result['id'], [])->getBody());
    }

    public static function galacticEventVotes(): iterable
    {
        yield 'majority accepts' => [['accept', 'accept', 'accept', 'accept', 'decline', 'decline'], true];
        yield 'majority declines' => [['accept', 'accept', 'decline', 'decline', 'decline', 'decline'], false];
        yield 'a tie means decline' => [['accept', 'accept', 'accept', 'decline', 'decline', 'decline'], false];
        yield 'nobody voted' => [[], false];
    }

    #[Test]
    #[DataProvider('galacticEventVotes')]
    public function playersVoteOnDrawnEvents(array $votes, bool $isAccepted): void
    {
        $result = $this->generate([
            'num_tables' => 2, 'num_bans' => 1, 'num_slices' => 4, 'num_factions' => 6,
            'galactic_events' => ['total_war' => 'forced', 'hidden_agenda' => 'accepted'],
        ]);
        $event = app()->events()->load($result['event']);
        $this->assertSame(['total_war'], $event->settings->galacticEvents);
        $this->assertSame(['hidden_agenda'], $event->proposedGalacticEvents);

        $this->voteOnEvents($event, array_values($event->players), $votes);
        $this->request('/api/event/close', ['event' => $event->id, 'admin' => $result['admin']]);

        foreach (app()->events()->load($event->id)->tables as $table) {
            $this->assertSame(
                $isAccepted ? ['total_war', 'hidden_agenda'] : ['total_war'],
                app()->repository->load($table->draftId)->settings->galacticEvents,
            );
        }
    }

    #[Test]
    public function tablesCanDecideOnEventsSeparately(): void
    {
        $result = $this->generate([
            'num_tables' => 2, 'num_bans' => 1, 'num_slices' => 4, 'num_factions' => 6, 'vote_scope' => 'table',
            'galactic_events' => ['hidden_agenda' => 'accepted'],
        ]);
        $event = app()->events()->load($result['event']);
        $this->voteOnEvents($event, $event->playersAt($event->tables[0]), ['accept', 'accept', 'decline']);
        $this->voteOnEvents($event, $event->playersAt($event->tables[1]), ['accept', 'decline', 'decline']);

        $tables = app()->events()->load($event->id)->tables;
        $this->assertSame(['hidden_agenda'], app()->repository->load($tables[0]->draftId)->settings->galacticEvents);
        $this->assertSame([], app()->repository->load($tables[1]->draftId)->settings->galacticEvents);
        $this->assertSame(['accept' => 2, 'decline' => 1], $tables[0]->galacticEventVotes['hidden_agenda']);
    }

    #[Test]
    public function playersHaveToAnswerForEveryEvent(): void
    {
        $result = $this->generate(['num_bans' => 1, 'galactic_events' => ['hidden_agenda' => 'accepted']]);
        $event = app()->events()->load($result['event']);

        foreach ([null, 'maybe', ''] as $answer) {
            $response = $this->voteOnEvent($event, array_values($event->players)[0], $answer);
            $this->assertSame(400, $response->code);
            $this->request('/api/event/claim', [
                'event' => $event->id,
                'player' => array_values($event->players)[0]->id->value,
                'unclaim' => 1,
                'admin' => $result['admin'],
            ]);
        }
    }

    private function voteOnEvents(Event $event, array $players, array $votes): void
    {
        foreach ($votes as $i => $vote) {
            $this->assertSame(200, $this->voteOnEvent($event, $players[$i], $vote)->code);
        }
    }

    private function voteOnEvent(Event $event, EventPlayer $player, ?string $vote): HttpResponse
    {
        $player = ['event' => $event->id, 'player' => $player->id->value];
        $secret = json_decode($this->request('/api/event/claim', $player)->getBody(), true)['secret'];

        return $this->request('/api/event/vote', [
            ...$player,
            'secret' => $secret,
            'ballot' => array_map(fn (Faction $f) => $f->name, array_slice($event->votableFactions(), 0, 3)),
            'galactic_events' => ['hidden_agenda' => $vote],
        ]);
    }

    #[Test]
    public function discordantStarsIsArchived(): void
    {
        $sets = [
            'tileSets' => ['PoK' => 'on', 'DSPlus' => 'on'],
            'factionSets' => ['BaseGame' => 'on', 'PoK' => 'on', 'DS' => 'on', 'DSPlus' => 'on'],
        ];

        $available = app()->repository->load($this->generate($sets)['id']);
        $this->assertContains(Edition::DISCORDANT_STARS, $available->settings->factionSets);

        $_ENV['DISCORDANT_STARS'] = 'false';

        try {
            $archived = app()->repository->load($this->generate($sets)['id']);
            // existing drafts keep their factions
            $existing = app()->repository->load($available->id);
        } finally {
            $_ENV['DISCORDANT_STARS'] = 'true';
        }

        $this->assertSame([Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS], $archived->settings->factionSets);
        $this->assertSame([Edition::BASE_GAME, Edition::PROPHECY_OF_KINGS], $archived->settings->tileSets);
        $this->assertContains(Edition::DISCORDANT_STARS, $existing->settings->factionSets);
    }

    #[Test]
    public function everyTableShowsTheSameGalacticEvents(): void
    {
        $result = $this->generate([
            'num_tables' => 2, 'num_slices' => 4, 'num_factions' => 6,
            'galactic_events' => ['minor_factions' => 'forced', 'total_war' => 'accepted', 'hidden_agenda' => 'accepted', 'age_of_commerce' => ''],
            'num_random_events' => 5,
        ]);
        $event = app()->events()->load($result['event']);
        $this->assertCount(3, $event->settings->galacticEvents);

        $pages = ['/e/' . $event->id, '/d/' . $event->tables[0]->draftId, '/d/' . $event->tables[1]->draftId];
        foreach ($pages as $page) {
            $html = $this->request($page, [])->getBody();
            foreach ($event->settings->galacticEvents as $id) {
                $this->assertStringContainsString(GalacticEvent::all()[$id]->name, $html);
            }
            $this->assertStringContainsString('still have 5 tiles', $html);
        }
    }
}
