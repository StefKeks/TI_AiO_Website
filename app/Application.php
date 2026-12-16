<?php

declare(strict_types=1);

namespace App;

use App\Draft\Commands\CleanUpDrafts;
use App\Draft\Exceptions\InvalidClaimException;
use App\Draft\Exceptions\InvalidDraftSettingsException;
use App\Draft\Exceptions\InvalidPickException;
use App\Draft\Exceptions\InvalidRequestException;
use App\Draft\Repository\DraftRepository;
use App\Draft\Repository\LocalDraftRepository;
use App\Draft\Repository\S3DraftRepository;
use App\Event\EventRepository;
use App\Game\GameRepository;
use App\Http\ChangesDrafts;
use App\Http\ErrorResponse;
use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Http\RequestHandler;
use App\Http\Route;
use App\Http\RouteMatch;
use App\Shared\Command;
use App\Shared\InvalidIdStringExcepion;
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

    /** @var array<callable> */
    private array $afterResponse = [];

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

    public function games(): GameRepository
    {
        return new GameRepository();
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
        } elseif (function_exists('litespeed_finish_request')) {
            litespeed_finish_request();
        }
        $this->runTasks();
        $this->cleanUpOnceADay();
        exit;
    }

    /** For anything that takes a while, like sending notifications. Runs when the visitor already has their answer. */
    public function afterResponse(callable $task): void
    {
        $this->afterResponse[] = $task;
    }

    private function runTasks(): void
    {
        foreach ($this->afterResponse as $task) {
            try {
                $task();
            } catch (\Throwable $e) {
                error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
            }
        }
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

    public function handleIncomingRequest(): HttpResponse
    {
        $lock = null;

        try {
            $handler = $this->handlerForRequest($_SERVER['REQUEST_URI']);
            if ($handler == null) {
                return new ErrorResponse('Page not found', 404, true);
            }
            if ($handler instanceof ChangesDrafts && $this->repository instanceof LocalDraftRepository) {
                $lock = $this->repository->lock();
            }

            return $handler->handle();
        } catch (InvalidPickException|InvalidClaimException|InvalidDraftSettingsException|InvalidRequestException|InvalidIdStringExcepion $e) {
            return new ErrorResponse($e->getMessage(), 400);
        } catch (\Exception $e) {
            return new ErrorResponse($e->getMessage());
        } catch (\TypeError|\ValueError $e) {
            // somebody sent something that isn't part of any form
            error_log($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());

            return new ErrorResponse('Invalid request', 400);
        } finally {
            if ($lock != null) {
                fclose($lock);
            }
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