<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Http\HttpResponse;

class HandleViewEventRequest extends EventRequestHandler
{
    protected bool $showErrorPage = true;

    protected function handleEvent(string $eventId): HttpResponse
    {
        return $this->html('templates/event.php', ['event' => app()->events()->load($eventId)]);
    }
}
