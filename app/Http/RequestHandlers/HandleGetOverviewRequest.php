<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\EventOverview;
use App\Http\HttpResponse;

class HandleGetOverviewRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        return $this->json((new EventOverview(app()->events()->load($eventId)))->toArray());
    }
}
