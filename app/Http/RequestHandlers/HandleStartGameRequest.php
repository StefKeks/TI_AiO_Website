<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\Game;
use App\Http\HttpResponse;

class HandleStartGameRequest extends GameRequestHandler
{
    protected function handleDraft(Draft $draft): HttpResponse
    {
        $this->nameOfParticipant($draft);

        $game = Game::fromDraft(
            $draft,
            (int) $this->stringParameter('target'),
            $this->stringParameter('clock') == 'on',
            time(),
        );
        app()->games()->create($game);

        return $this->gameJson($game);
    }
}