<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\Commands\OpenTables;
use App\Event\Event;
use App\Event\EventException;
use App\Http\HttpResponse;

class HandleCloseVotingRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        return app()->events()->update($eventId, function (Event $event) {
            if (! $event->secrets->checkAdminSecret($this->stringParameter('admin'))) {
                throw EventException::notAllowed();
            }
            dispatch(new OpenTables($event, true));

            return $this->eventJson($event);
        });
    }
}
