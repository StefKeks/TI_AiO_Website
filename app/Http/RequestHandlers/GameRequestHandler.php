<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\Game;
use App\Game\GameException;
use App\Game\GameView;
use App\Game\NeedsConfirmation;
use App\Http\HttpResponse;

abstract class GameRequestHandler extends DraftRequestHandler
{
    /** Whether errors are shown as a page, instead of json */
    protected bool $showErrorPage = false;

    public function handle(): HttpResponse
    {
        try {
            $draft = $this->loadDraftByUrlId() ?? throw new GameException(t('Draft not found'), 404);

            return $this->handleDraft($draft);
        } catch (NeedsConfirmation $e) {
            return $this->json(['error' => $e->getMessage(), 'confirm' => true], $e->getCode());
        } catch (GameException $e) {
            return $this->error($e->getMessage(), $e->getCode(), $this->showErrorPage);
        }
    }

    abstract protected function handleDraft(Draft $draft): HttpResponse;

    protected function stringParameter(string $key): string
    {
        $value = $this->request->get($key, '');

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Everyone who plays at this table can keep track of everything. The log shows who did what.
     *
     * @return string name of the visitor
     */
    protected function nameOfParticipant(Draft $draft): string
    {
        $secret = $this->stringParameter('secret');
        $playerId = $secret != '' ? $draft->secrets->playerIdBySecret($secret) : null;

        if ($playerId != null) {
            return $draft->playerById($playerId)->name;
        }
        if ($draft->secrets->checkAdminSecret($this->stringParameter('admin'))) {
            return 'Admin';
        }

        throw GameException::notAllowed();
    }

    protected function gameJson(?Game $game): HttpResponse
    {
        return $this->json($game != null ? (new GameView($game, time()))->toArray() : ['started' => false]);
    }
}