<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Http\HttpResponse;

class HandleGetGameRequest extends GameRequestHandler
{
    protected function handleDraft(Draft $draft): HttpResponse
    {
        if (! app()->games()->exists($draft->id)) {
            return $this->gameJson(null);
        }
        $game = app()->games()->load($draft->id);

        // phones ask for this every few seconds, and most of the time nothing has happened
        return $this->stringParameter('version') === $game->version()
            ? $this->json(['unchanged' => true])
            : $this->gameJson($game);
    }
}