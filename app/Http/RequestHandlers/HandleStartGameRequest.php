<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\Game;
use App\Http\HttpResponse;
use App\Push\TurnNotifier;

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
        app()->afterResponse(fn () => (new TurnNotifier($draft))->gameChanged($game, null));

        return $this->gameJson($game);
    }
}