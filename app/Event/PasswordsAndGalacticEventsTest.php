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
    public function playersChooseAPasswordWhenTheyClaim(): void
    {
        $result = $this->generate(['admin_password' => 'boss']);
        $this->assertSame('boss', $result['admin']);

        $draft = app()->repository->load($result['id']);
        $this->assertArrayNotHasKey('locked_players', $draft->toArray());
        $amy = $this->playerId($draft->players, 'Amy');

        $claim = fn (string $name, array $extra = []) => $this->request('/api/claim', [
            'draft' => $result['id'], 'player' => $this->playerId($draft->players, $name), ...$extra,
        ]);
        $secret = fn (HttpResponse $response) => json_decode($response->getBody(), true)['secret'];

        $first = $claim('Amy', ['password' => ' apple ']);
        $this->assertSame(200, $first->code);
        $this->assertStringNotContainsString('apple', $first->getBody());
        $this->assertSame([$amy], json_decode($first->getBody(), true)['draft']['locked_players']);

        // logging in on another device
        $this->assertSame($secret($first), $secret($claim('Amy', ['password' => 'apple'])));
        $this->assertSame(403, $claim('Amy')->code);
        $this->assertSame(403, $claim('Amy', ['password' => 'pear'])->code);

        // a password is optional, but without one you can't log in again
        $this->assertSame(200, $claim('Ben', ['password' => ' '])->code);
        $this->assertSame(400, $claim('Ben', ['password' => 'guess'])->code);
        $this->assertSame(200, $claim('Dan', ['password' => ['not', 'text']])->code);

        // once the admin releases a name, it can be claimed with a new password
        $this->assertSame(403, $claim('Amy', ['unclaim' => 1])->code);
        $this->assertSame(200, $claim('Amy', ['unclaim' => 1, 'admin' => 'boss'])->code);
        $second = $claim('Amy', ['password' => 'plum']);
        $this->assertSame(200, $second->code);
        $this->assertNotSame($secret($first), $secret($second));
        $this->assertSame(403, $claim('Amy', ['password' => 'apple'])->code);
    }

    #[Test]
    public function passwordsFromTheVoteWorkAtTheTable(): void
    {
        $result = $this->generate(['num_tables' => 2, 'num_bans' => 1, 'num_slices' => 4, 'num_factions' => 6]);
        $event = app()->events()->load($result['event']);
        $amy = $this->playerId($event->players, 'Amy');
        $claim = fn (array $extra = []) => $this->request('/api/event/claim', [
            'event' => $event->id, 'player' => $amy, ...$extra,
        ]);

        $response = $claim(['password' => 'apple']);
        $this->assertStringNotContainsString('apple', $response->getBody());
        $secret = json_decode($response->getBody(), true)['secret'];
        $this->assertSame(403, $claim(['password' => 'wrong'])->code);
        $this->assertSame($secret, json_decode($claim(['password' => 'apple'])->getBody(), true)['secret']);

        // released by the admin
        $this->assertSame(200, $claim(['unclaim' => 1, 'admin' => $result['admin']])->code);
        $secret = json_decode($claim(['password' => 'plum'])->getBody(), true)['secret'];

        $this->request('/api/event/close', ['event' => $event->id, 'admin' => $result['admin']]);
        foreach (app()->events()->load($event->id)->tables as $table) {
            $draft = app()->repository->load($table->draftId);
            if (! isset($draft->players[$amy])) {
                $this->assertSame([], $draft->secrets->playerPasswords);

                continue;
            }
            $login = $this->request('/api/claim', ['draft' => $draft->id, 'player' => $amy, 'password' => 'plum']);
            $this->assertSame($secret, json_decode($login->getBody(), true)['secret']);
        }
    }

    #[Test]
    public function thereAreTwentyGalacticEvents(): void
    {
        $this->assertCount(20, GalacticEvent::all());
        foreach (GalacticEvent::all() as $id => $event) {
            $this->assertSame($id, $event->id);
            $this->assertNotEmpty($event->summary);
            $this->assertLessThanOrEqual(110, strlen($event->summary), $id);
            $this->assertGreaterThanOrEqual(2, count($event->effect));
            $this->assertNotContains('', $event->effect);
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
