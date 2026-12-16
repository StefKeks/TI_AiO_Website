<?php

declare(strict_types=1);

namespace App\Game;

use App\Draft\Commands\CleanUpDrafts;
use App\Draft\Commands\GenerateDraft;
use App\Draft\Draft;
use App\Draft\PlayerId;
use App\Draft\Repository\LocalDraftRepository;
use App\Http\HttpResponse;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;

class GameRequestsTest extends TestCase
{
    use CompletesDrafts;

    /** @var array<string> */
    private array $draftIds = [];

    #[After]
    public function deleteFiles(): void
    {
        foreach ($this->draftIds as $id) {
            foreach (['draft_', 'game_'] as $type) {
                $file = 'tmp/test-drafts/' . $type . $id . '.json';
                if (file_exists($file)) {
                    unlink($file);
                }
            }
        }
        if (file_exists('tmp/test-drafts/history.jsonl')) {
            unlink('tmp/test-drafts/history.jsonl');
        }
    }

    private function draft(bool $done = true, array $settings = []): Draft
    {
        $draft = (new GenerateDraft(DraftSettingsFactory::make([
            'playerNames' => ['Amy', '<b>Ben</b>', 'Cat', 'Dan'],
            'numberOfSlices' => 5,
            'numberOfFactions' => 6,
            'minimumTwoAlphaBetaWormholes' => false,
            'minimumLegendaryPlanets' => 0,
            ...$settings,
        ])))->handle();
        $this->draftIds[] = $draft->id;
        if ($done) {
            $this->completeDraft($draft);
        }
        app()->repository->save($draft);

        return $draft;
    }

    private function request(string $route, array $data = []): HttpResponse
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

    private function start(Draft $draft, array $data = []): array
    {
        return $this->json($this->request('/api/game/' . $draft->id . '/start', [
            'admin' => $draft->secrets->adminSecret, 'target' => '10', 'clock' => 'on', ...$data,
        ]));
    }

    private function act(Draft $draft, array $data, int $code = 200): array
    {
        return $this->json($this->request('/api/game/' . $draft->id . '/action', [
            'admin' => $draft->secrets->adminSecret, ...$data,
        ]), $code);
    }

    #[Test]
    public function everythingFromTheDraftIsFilledIn(): void
    {
        $draft = $this->draft();
        $this->assertSame(['started' => false], $this->json($this->request('/api/game/' . $draft->id)));

        $game = $this->start($draft);
        $this->assertTrue($game['started']);
        $this->assertSame(2, $game['cards_per_player']);
        foreach ($game['players'] as $position => $player) {
            $drafted = $draft->playerById(PlayerId::fromString($player['id']));
            $this->assertSame([(string) $position, $drafted->pickedFaction, $drafted->name], [$drafted->pickedPosition, $player['faction'], $player['name']]);
            $this->assertNotEmpty($player['faction_id']);
        }
        $this->assertSame($game['players'][0]['id'], $game['speaker']);

        $again = $this->request('/api/game/' . $draft->id . '/start', ['admin' => $draft->secrets->adminSecret, 'target' => '10']);
        $this->assertStringContainsString('already been started', $this->json($again, 409)['error']);
    }

    #[Test]
    public function theDraftHasToBeDone(): void
    {
        $draft = $this->draft(false);
        $start = fn (array $data) => $this->request('/api/game/' . $draft->id . '/start', ['admin' => $draft->secrets->adminSecret, ...$data]);

        $this->assertStringContainsString('Finish the draft', $this->json($start(['target' => '10']), 400)['error']);
        $this->assertStringContainsString('can start as soon as', $this->request('/d/' . $draft->id . '/game')->getBody());
        $this->json($this->request('/api/game/doesnotexist'), 404);
        $this->json($this->request('/api/game/' . $draft->id . '/action', ['admin' => $draft->secrets->adminSecret, 'type' => 'pause']), 404);

        $done = $this->draft();
        $this->json($this->request('/api/game/' . $done->id . '/start', ['admin' => $done->secrets->adminSecret, 'target' => '100']), 400);
        $this->assertFalse(app()->games()->exists($done->id));
    }

    #[Test]
    public function onlyPeopleAtTheTableCanChangeAnything(): void
    {
        $draft = $this->draft();
        $amy = array_find($draft->players, fn ($p) => $p->name == 'Amy');
        $secret = $draft->secrets->generateSecretForPlayer($amy->id);
        app()->repository->save($draft);

        foreach ([[], ['secret' => 'wrong'], ['admin' => 'wrong'], ['admin' => ['x']], ['secret' => '', 'admin' => '']] as $credentials) {
            $this->json($this->request('/api/game/' . $draft->id . '/start', [...$credentials, 'target' => '10']), 403);
        }
        $this->start($draft);
        $this->json($this->request('/api/game/' . $draft->id . '/action', ['type' => 'points', 'player' => $amy->id->value, 'amount' => 1]), 403);

        $game = $this->json($this->request('/api/game/' . $draft->id . '/action', [
            'secret' => $secret, 'type' => 'points', 'player' => $amy->id->value, 'amount' => '1', 'note' => ' Agenda ',
        ]));
        $this->assertSame(['text' => 'Amy: Agenda (+1)', 'by' => 'Amy'], array_intersect_key($game['log'][0], ['text' => 1, 'by' => 1]));

        $this->json($this->request('/api/game/' . $draft->id . '/delete', ['secret' => $secret]), 403);
        $this->assertSame(['started' => false], $this->json($this->request('/api/game/' . $draft->id . '/delete', ['admin' => $draft->secrets->adminSecret])));
        $this->assertFalse(app()->games()->exists($draft->id));
    }

    #[Test]
    public function unusualThingsHaveToBeConfirmed(): void
    {
        $draft = $this->draft();
        $game = $this->start($draft);
        $reveal = ['type' => 'reveal', 'objective' => 'subdue_the_galaxy'];

        $this->assertTrue($this->act($draft, $reveal, 409)['confirm']);
        $this->assertSame($game['revision'], $this->json($this->request('/api/game/' . $draft->id))['revision']);
        $this->assertSame('Subdue the Galaxy', $this->act($draft, [...$reveal, 'confirmed' => '1'])['objectives'][0]['name']);

        // not something that can be confirmed
        $this->assertArrayNotHasKey('confirm', $this->act($draft, ['type' => 'undo', 'revision' => '0'], 409));
        $this->assertSame([], $this->act($draft, ['type' => 'undo', 'revision' => '1'])['objectives']);
        foreach ([[], ['type' => 'nonsense'], ['type' => 'score', 'player' => 'x'], ['type' => ['x']], ['type' => 'pick_card', 'player' => $game['speaker'], 'card' => 'abc']] as $action) {
            $this->assertArrayNotHasKey('confirm', $this->act($draft, $action, 400));
        }
    }

    #[Test]
    public function nothingIsSentIfNothingHasChanged(): void
    {
        $draft = $this->draft();
        $game = $this->start($draft);
        $poll = function (string $version) use ($draft) {
            $_GET = ['version' => $version];

            try {
                return $this->json($this->request('/api/game/' . $draft->id . '?version=' . $version));
            } finally {
                $_GET = [];
            }
        };

        $this->assertSame(['unchanged' => true], $poll($game['version']));
        $this->act($draft, ['type' => 'resume']);
        $this->assertSame($game['revision'] + 1, $poll($game['version'])['revision']);
    }

    #[Test]
    public function thePageDoesntContainSecrets(): void
    {
        $draft = $this->draft();
        $this->start($draft);
        $html = $this->request('/d/' . $draft->id . '/game')->getBody();

        $this->assertStringContainsString('window.game_data = {"started":true', $html);
        $this->assertStringNotContainsString($draft->secrets->adminSecret, $html);
        $this->assertStringNotContainsString('<b>Ben', $html);
        $this->assertSame(404, $this->request('/d/doesnotexist/game')->code);
    }

    #[Test]
    public function aGameIsDeletedTogetherWithItsDraft(): void
    {
        $draft = $this->draft();
        $this->start($draft);
        $old = time() - 200 * 24 * 60 * 60;
        $cleanUp = new CleanUpDrafts(new LocalDraftRepository(), 180);

        // still being played
        touch('tmp/test-drafts/draft_' . $draft->id . '.json', $old);
        $cleanUp->handle();
        $this->assertTrue(app()->games()->exists($draft->id));

        touch('tmp/test-drafts/game_' . $draft->id . '.json', $old);
        clearstatcache();
        $cleanUp->handle();
        $this->assertFalse(app()->games()->exists($draft->id));
        $this->assertFileDoesNotExist('tmp/test-drafts/draft_' . $draft->id . '.json');
    }
}
