<?php

declare(strict_types=1);

namespace App\Stats;

use App\Draft\Commands\CleanUpDrafts;
use App\Draft\Commands\GenerateDraft;
use App\Draft\Commands\UndoLastPick;
use App\Draft\Draft;
use App\Draft\Repository\LocalDraftRepository;
use App\Testing\CompletesDrafts;
use App\Testing\Factories\DraftSettingsFactory;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\After;
use PHPUnit\Framework\Attributes\Before;
use PHPUnit\Framework\Attributes\Test;

class StatisticsTest extends TestCase
{
    use CompletesDrafts;

    private const ARCHIVE = 'tmp/test-drafts/history.jsonl';

    /** @var array<string> */
    private array $draftIds = [];

    #[Before]
    #[After]
    public function deleteFiles(): void
    {
        if (file_exists(self::ARCHIVE)) {
            unlink(self::ARCHIVE);
        }
        $repository = new LocalDraftRepository();
        foreach ($this->draftIds as $id) {
            if ($repository->exists($id)) {
                $repository->delete($id);
            }
        }
    }

    private function draft(): Draft
    {
        $draft = (new GenerateDraft(DraftSettingsFactory::make([
            'numberOfPlayers' => 3,
            'minimumTwoAlphaBetaWormholes' => false,
            'minimumLegendaryPlanets' => 0,
        ])))->handle();
        app()->repository->save($draft);
        $this->draftIds[] = $draft->id;

        return $draft;
    }

    private function makeOld(Draft $draft): void
    {
        touch('tmp/test-drafts/draft_' . $draft->id . '.json', time() - 200 * 24 * 60 * 60);
    }

    private function slice(float $resources): array
    {
        return ['resources' => $resources, 'influence' => 4, 'legendaries' => 1, 'specialties' => 0, 'wormholes' => 2];
    }

    #[Test]
    public function itCountsPicksAndBans(): void
    {
        $pick = fn (int $player, string $category, string $value) => ['player' => $player, 'category' => $category, 'value' => $value];
        $stats = new Statistics([
            new DraftRecord(['A', 'B', 'C'], ['D'], [$this->slice(1), $this->slice(5), $this->slice(3)], [
                $pick(0, 'faction', 'B'), $pick(1, 'slice', '1'), $pick(1, 'faction', 'A'),
                $pick(0, 'slice', '2'), $pick(0, 'position', '1'), $pick(1, 'position', '0'),
            ]),
            new DraftRecord(['A', 'B', 'C'], [], [$this->slice(2), $this->slice(7), $this->slice(4)], [
                $pick(0, 'faction', 'B'), $pick(1, 'faction', 'C'), $pick(1, 'slice', '1'),
                $pick(0, 'slice', '2'), $pick(0, 'position', '0'), $pick(1, 'position', '1'),
            ]),
        ]);

        $this->assertSame(2, $stats->numberOfDrafts());
        $this->assertSame(1, $stats->numberOfDraftsWithBans());

        $factions = $stats->factions();
        $this->assertSame(['B', 'A', 'C', 'D'], array_keys($factions));
        $this->assertEquals(['available' => 2, 'picked' => 2, 'order' => 1.0, 'first' => 2, 'banned' => 0], $factions['B']);
        $this->assertEquals(['available' => 0, 'picked' => 0, 'order' => null, 'first' => 0, 'banned' => 1], $factions['D']);

        $slices = $stats->slices();
        $this->assertSame([1, 2, 0], array_keys($slices));
        $this->assertEquals([6, 3.5, 1.5], array_column($slices, 'resources'));
        $this->assertSame(2, $slices[0]['count']);

        $this->assertEquals([0 => 1.5, 1 => 1.5], $stats->positions());
        $this->assertEquals(['faction' => 0.75, 'slice' => 0.25, 'position' => 0], $stats->firstPicks());
    }

    #[Test]
    public function oldDraftsAreDeletedButStillCounted(): void
    {
        $completed = $this->completeDraft($this->draft());
        $unfinished = $this->draft();
        $recent = $this->completeDraft($this->draft());
        $this->makeOld($completed);
        $this->makeOld($unfinished);

        $repository = new LocalDraftRepository();
        $this->assertSame(2, (new CleanUpDrafts($repository, 180))->handle());

        $this->assertFalse($repository->exists($completed->id));
        $this->assertFalse($repository->exists($unfinished->id));
        $this->assertTrue($repository->exists($recent->id));

        // only the completed one ends up in the archive, without anything personal
        $this->assertEquals([DraftRecord::fromDraft($completed)], (new RecordArchive())->all());
        $content = file_get_contents(self::ARCHIVE);
        $this->assertStringNotContainsString($completed->id, $content);
        foreach ($completed->players as $player) {
            $this->assertStringNotContainsString($player->name, $content);
            $this->assertStringNotContainsString($player->id->value, $content);
        }

        $records = (new RecordArchive())->withCurrentDrafts($repository);
        $this->assertContainsEquals(DraftRecord::fromDraft($completed), $records);
        $this->assertContainsEquals(DraftRecord::fromDraft($recent), $records);
    }

    #[Test]
    public function thePageWorksWithAndWithoutDrafts(): void
    {
        $this->completeDraft($this->draft());
        $html = app()->handlerForRequest('/stats')->handle()->getBody();
        $this->assertStringContainsString('Most popular factions', $html);

        $empty = (new \App\Http\RequestHandlers\HandleViewFormRequest(\App\Http\HttpRequest::fromRequest()))
            ->html('templates/stats.php', ['stats' => new Statistics([])])->getBody();
        $this->assertStringContainsString('No completed drafts yet', $empty);
    }

    #[Test]
    public function theClockStartsWithTheFirstPick(): void
    {
        $draft = $this->draft();
        $this->assertArrayNotHasKey('turn_seconds', $draft->toArray());

        $this->completeDraft($draft);
        $this->assertNull($draft->turnStartedAt);

        (new UndoLastPick($draft))->handle();
        $this->assertNotNull($draft->turnStartedAt);
        $draft->turnStartedAt -= 90;
        $this->assertEqualsWithDelta(90, $draft->toArray()['turn_seconds'], 2);
        $this->assertSame($draft->turnStartedAt, Draft::fromJson(json_decode($draft->toFileContent(), true))->turnStartedAt);
    }
}
