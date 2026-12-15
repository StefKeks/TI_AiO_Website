<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\EventOverview;
use App\Http\HttpResponse;

class HandleViewOverviewRequest extends EventRequestHandler
{
    protected bool $showErrorPage = true;

    protected function handleEvent(string $eventId): HttpResponse
    {
        $event = app()->events()->load($eventId);

        return $this->html('templates/overview.php', [
            'event' => $event,
            'overview' => (new EventOverview($event))->toArray(),
        ]);
    }
}
