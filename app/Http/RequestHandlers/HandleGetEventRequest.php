<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Http\HttpResponse;

class HandleGetEventRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        return $this->eventJson(app()->events()->load($eventId));
    }
}
