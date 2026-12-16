<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\GameException;
use App\Http\HttpResponse;

/** To start over, for example because the draft has changed */
class HandleDeleteGameRequest extends GameRequestHandler
{
    protected function handleDraft(Draft $draft): HttpResponse
    {
        if (! $draft->secrets->checkTableAdminSecret($this->stringParameter('admin'))) {
            throw new GameException(t('Only the admin can start the game over'), 403);
        }

        app()->games()->delete($draft->id);

        return $this->gameJson(null);
    }
}