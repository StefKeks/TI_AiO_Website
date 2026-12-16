<?php

declare(strict_types=1);

namespace App;

use App\Http\ChangesDrafts;
use App\Http\RequestHandlers\HandleClaimOrUnclaimPlayerRequest;
use App\Http\RequestHandlers\HandleGenerateDraftRequest;
use App\Http\RequestHandlers\HandleGetDraftRequest;
use App\Http\RequestHandlers\HandlePickRequest;
use App\Http\RequestHandlers\HandleRegenerateDraftRequest;
use App\Http\RequestHandlers\HandleRestoreClaimRequest;
use App\Http\RequestHandlers\HandleUndoRequest;
use App\Http\RequestHandlers\HandleViewDraftRequest;
use App\Http\RequestHandlers\HandleViewFormRequest;
use App\Testing\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;

/**
 * @todo: fix trailing slash
 */
class ApplicationTest extends TestCase
{
    public static function allRoutes()
    {
        yield 'For viewing the form' => [
            'route' => '/',
            'handler' => HandleViewFormRequest::class,
        ];

        yield 'For viewing a draft' => [
            'route' => '/d/1234',
            'handler' => HandleViewDraftRequest::class,
        ];

        yield 'For fetching draft data' => [
            'route' => '/api/draft/1234',
            'handler' => HandleGetDraftRequest::class,
        ];

        yield 'For generating a draft' => [
            'route' => '/api/generate',
            'handler' => HandleGenerateDraftRequest::class,
        ];

        yield 'For making a pick' => [
            'route' => '/api/pick',
            'handler' => HandlePickRequest::class,
        ];

        yield 'For claiming a player' => [
            'route' => '/api/claim',
            'handler' => HandleClaimOrUnclaimPlayerRequest::class,
        ];

        yield 'For restoring a claim' => [
            'route' => '/api/restore',
            'handler' => HandleRestoreClaimRequest::class,
        ];

        yield 'For undoing a pick' => [
            'route' => '/api/undo',
            'handler' => HandleUndoRequest::class,
        ];

        yield 'For regenerating a draft' => [
            'route' => '/api/regenerate',
            'handler' => HandleRegenerateDraftRequest::class,
        ];
    }

    #[Test]
    #[DataProvider('allRoutes')]
    public function itHasHandlerForAllRoutes($route, $handler): void
    {
        $application = new Application();
        $determinedHandler = $application->handlerForRequest($route);

        $this->assertInstanceOf($handler, $determinedHandler);
    }

    public static function brokenRequests()
    {
        yield 'a list instead of text' => ['/api/claim', ['draft' => ['x'], 'player' => 'y']];
        yield 'nothing at all' => ['/api/pick', []];
        yield 'broken characters' => ['/api/generate', ['num_players' => '3', 'player' => ["\xff", 'b', 'c']]];
        yield 'unknown setting' => ['/api/generate', ['alliance_on' => '1', 'alliance_teams' => 'nonsense']];
        // no slice is worth this much
        yield 'impossible slices' => ['/api/generate', ['num_players' => '3', 'player' => ['a', 'b', 'c'], 'num_slices' => '3', 'num_factions' => '3', 'factionSets' => ['BaseGame' => 'on'], 'min_total' => '50', 'max_total' => '60']];
        yield 'a million players' => ['/api/generate', ['num_players' => '99999999999999999999', 'num_slices' => '4', 'num_factions' => '6', 'player' => ['a', 'b']]];
    }

    #[Test]
    #[DataProvider('brokenRequests')]
    public function brokenRequestsAreRefused(string $path, array $post): void
    {
        $_SERVER['REQUEST_URI'] = $path;
        $_POST = $post;
        $log = ini_set('error_log', '/dev/null');

        try {
            $response = app()->handleIncomingRequest();
        } finally {
            $_POST = [];
            ini_set('error_log', (string) $log);
        }

        $this->assertSame(400, $response->code);
        $this->assertArrayHasKey('error', json_decode($response->getBody(), true));
        if ($this->dataName() == 'impossible slices') {
            $this->assertStringContainsString('no valid slices', $response->getBody());
        }
    }

    #[Test]
    public function draftIdsCantPointToOtherFiles(): void
    {
        $_SERVER['REQUEST_URI'] = '/api/claim';
        $_POST = ['draft' => '../drafts', 'player' => 'x'];

        $response = app()->handleIncomingRequest();
        $_POST = [];

        $this->assertSame(404, $response->code);
    }

    #[Test]
    public function requestsThatChangeDraftsWaitForEachOther(): void
    {
        $handlers = [];
        foreach (include 'app/routes.php' as $handler) {
            $source = (string) file_get_contents((string) (new \ReflectionClass($handler))->getFileName());
            $changesDraft = str_contains($source, 'repository->save')
                || preg_match('/new (PlayerPick|UndoLastPick|ClaimPlayer|UnclaimPlayer|RegenerateDraft)\(/', $source) === 1;
            // nobody knows about a new draft yet
            if ($changesDraft && $handler != HandleGenerateDraftRequest::class) {
                $handlers[] = $handler;
                $this->assertTrue(is_subclass_of($handler, ChangesDrafts::class), $handler);
            }
        }

        $this->assertCount(6, $handlers);
    }
}
