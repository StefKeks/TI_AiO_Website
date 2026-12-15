<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Commands\CleanUpDrafts;
use App\Draft\Repository\LocalDraftRepository;
use App\Event\Commands\CreateEvent;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Test;

class EventOverviewTest extends TestCase
{
    use CompletesDrafts;

    /** @var array<string> */
    private array $files = [];

    #[After]
    public function deleteFiles(): void
    {
        foreach ([...$this->files, 'tmp/test-drafts/history.jsonl'] as $file) {
            if (file_exists($file)) {
                unlink($file);
            }
        }
    }

    private function event(BanSettings $bans): Event
    {
        $settings = DraftSettingsFactory::make([
            'numberOfPlayers' => 6,
            'numberOfSlices' => 4,
            'numberOfFactions' => 6,
            'minimumTwoAlphaBetaWormholes' => false,
            'minimumLegendaryPlanets' => 0,
        ]);
        $settings->showTimer = true;
        $event = (new CreateEvent($settings, 2, $bans))->handle();
        $this->files[] = 'tmp/test-drafts/event_' . $event->id . '.json';
        foreach ($event->tables as $table) {
            $this->files[] = 'tmp/test-drafts/draft_' . $table->draftId . '.json';
        }

        return $event;
    }

    private function overview(Event $event): array
    {
        $response = app()->handlerForRequest('/api/event/' . $event->id . '/overview')->handle();
        $this->assertSame(200, $response->code);

        return json_decode($response->getBody(), true)['tables'];
    }

    #[Test]
    public function itShowsTheProgressOfEveryTable(): void
    {
        $event = $this->event(new BanSettings(0));
        $draft = $this->completeDraft(app()->repository->load($event->tables[0]->draftId));
        [$done, $drafting] = $this->overview($event);

        $this->assertSame(['done', 9, 9], [$done['state'], $done['steps'], $done['steps_done']]);
        $this->assertSame(['Speaker', '2nd', '3rd'], array_column($done['players'], 'position'));
        $this->assertNotContains(null, array_column($done['players'], 'faction_id'));
        $this->assertSame(['drafting', 0], [$drafting['state'], $drafting['steps_done']]);
        $this->assertCount(1, array_filter(array_column($drafting['players'], 'current')));

        $page = app()->handlerForRequest('/e/' . $event->id . '/overview')->handle();
        $this->assertStringNotContainsString($event->secrets->adminSecret, $page->getBody());
        $this->assertStringNotContainsString($draft->secrets->adminSecret, $page->getBody());
    }

    #[Test]
    public function itShowsWhoHasVoted(): void
    {
        $event = $this->event(new BanSettings(1));
        $tables = $this->overview($event);

        $this->assertSame(['voting', 'voting'], array_column($tables, 'state'));
        $this->assertSame([3, 3], array_column($tables, 'steps'));
        $this->assertSame([false, false, false], array_column($tables[0]['players'], 'voted'));
    }

    #[Test]
    public function oldEventsAreDeletedTogetherWithTheirDrafts(): void
    {
        $event = $this->event(new BanSettings(0));
        $old = time() - 200 * 24 * 60 * 60;
        $cleanUp = new CleanUpDrafts(new LocalDraftRepository(), 180);

        // one of the tables is still being used
        touch($this->files[0], $old);
        touch($this->files[1], $old);
        $cleanUp->handle();
        $this->assertFileExists($this->files[0]);
        $this->assertFileDoesNotExist($this->files[1]);
        $this->assertSame(['deleted', 'drafting'], array_column($this->overview($event), 'state'));

        touch($this->files[2], $old);
        $cleanUp->handle();
        $this->assertFileDoesNotExist($this->files[0]);
        $this->assertFileDoesNotExist($this->files[2]);
    }
}
