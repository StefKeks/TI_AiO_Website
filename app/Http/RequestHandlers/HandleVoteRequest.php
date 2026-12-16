<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\Commands\OpenTables;
use App\Event\Event;
use App\Http\HttpResponse;

class HandleVoteRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        $playerId = $this->playerId();

        return app()->events()->update($eventId, function (Event $event) use ($playerId) {
            $event->vote(
                $playerId,
                $this->stringParameter('secret'),
                $this->request->get('ballot'),
                $this->request->get('galactic_events', []),
                $this->stringParameter('pass') == '1',
                $this->stringParameter('admin'),
            );
            dispatch(new OpenTables($event));

            return $this->eventJson($event);
        });
    }
}
