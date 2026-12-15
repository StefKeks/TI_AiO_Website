<?php

declare(strict_types=1);

namespace App;

use App\Draft\Commands\CleanUpDrafts;
use App\Draft\Repository\DraftRepository;
use App\Draft\Repository\LocalDraftRepository;
use App\Draft\Repository\S3DraftRepository;
use App\Event\EventRepository;
use App\Http\ErrorResponse;
use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Http\RequestHandler;
use App\Http\Route;
use App\Http\RouteMatch;
use App\Shared\Command;
use App\Testing\DispatcherSpy;

/**
 * Unsure why I did this from scratch. I was on a bit of a refactoring roll and I couldn't resist.
 */
final class Application
{
    public readonly DraftRepository $repository;
    private static self $instance;

    public bool $spyOnDispatcher = false;
    public DispatcherSpy $spy;

    public function __construct()
    {
        if (env('STORAGE', ' local') == 'spaces') {
            $this->repository = new S3DraftRepository();
        } else {
            $this->repository = new LocalDraftRepository();
        }
    }

    public function events(): EventRepository
    {
        return new EventRepository();
    }

    public function run(): void
    {
        $response = $this->handleIncomingRequest();

        http_response_code($response->code);
        header('Content-type: ' . $response->getContentType());
        echo $response->getBody();

        // don't let visitors wait for this
        if (function_exists('fastcgi_finish_request')) {
            fastcgi_finish_request();
        }
        $this->cleanUpOnceADay();
        exit;
    }

    private function cleanUpOnceADay(): void
    {
        $daysToKeep = (int) env('KEEP_DRAFTS_DAYS', 180);
        $lastCleanup = env('STORAGE_PATH') . '/last_cleanup';

        if (
            ! $this->repository instanceof LocalDraftRepository ||
            $daysToKeep < 1 ||
            (file_exists($lastCleanup) && filemtime($lastCleanup) > time() - 24 * 60 * 60)
        ) {
            return;
        }

        try {
            if (@touch($lastCleanup)) {
                $this->handle(new CleanUpDrafts($this->repository, $daysToKeep));
            }
        } catch (\Throwable $e) {
            error_log('Could not clean up drafts: ' . $e->getMessage());
        }
    }

    private function handleIncomingRequest(): HttpResponse
    {
        try {
            $handler = $this->handlerForRequest($_SERVER['REQUEST_URI']);
            if ($handler == null) {
                return new ErrorResponse('Page not found', 404, true);
            } else {
                return $handler->handle();
            }

        } catch (\Exception $e) {
            return new ErrorResponse($e->getMessage());
        }
    }

    private function matchToRoute(string $path): ?RouteMatch
    {
        $routes = include 'app/routes.php';

        foreach($routes as $route => $handlerClass) {
            $route = new Route($route, $handlerClass);
            $match = $route->match($path);

            if ($match != null) {
                return $match;
            }
        }

        return null;
    }

    public function handlerForRequest(string $requestUri): ?RequestHandler
    {
        $requestChunks = explode('?', $requestUri);

        $match = $this->matchToRoute($requestChunks[0]);

        if ($match == null) {
            return null;
        } else {
            $request = HttpRequest::fromRequest($match->requestParameters);

            $handler = new $match->requestHandlerClass($request);

            if (! $handler instanceof RequestHandler) {
                throw new \Exception('Handler does not implement RequestHandler');
            }

            return $handler;
        }
    }

    public function spyOnDispatcher($commandReturnValue = null): void
    {
        $this->spyOnDispatcher = true;
        $this->spy = new DispatcherSpy($commandReturnValue);
    }

    public function dontSpyOnDispatcher(): void
    {
        $this->spyOnDispatcher = false;
        unset($this->spy);
    }

    public function handle(Command $command)
    {
        if ($this->spyOnDispatcher) {
            return $this->spy->handle($command);
        } else {
            return $command->handle();
        }
    }

    public static function getInstance(): self
    {
        if (! isset(self::$instance)) {
            self::$instance = new Application();
        }

        return self::$instance;
    }
}