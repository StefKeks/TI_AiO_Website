<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\GameView;
use App\Http\HttpResponse;

class HandleViewGameRequest extends GameRequestHandler
{
    protected bool $showErrorPage = true;

    protected function handleDraft(Draft $draft): HttpResponse
    {
        return $this->html('templates/game.php', [
            'draft' => $draft,
            'game' => app()->games()->exists($draft->id)
                ? (new GameView(app()->games()->load($draft->id), time()))->toArray()
                : ['started' => false],
        ]);
    }
}