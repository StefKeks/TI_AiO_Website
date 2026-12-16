<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Http\HttpResponse;
use App\TwilightImperium\Components;

class HandleViewComponentsRequest extends GameRequestHandler
{
    protected bool $showErrorPage = true;

    protected function handleDraft(Draft $draft): HttpResponse
    {
        $players = array_values($draft->players);
        usort($players, fn ($a, $b) => (int) $a->pickedPosition <=> (int) $b->pickedPosition);

        return $this->html('templates/components.php', [
            'draft' => $draft,
            'players' => $draft->isDone ? $players : [],
            'components' => Components::forGame($draft->settings, array_column($players, 'pickedFaction')),
        ]);
    }
}