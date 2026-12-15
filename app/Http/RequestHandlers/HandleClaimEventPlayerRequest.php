<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\Event;
use App\Http\HttpResponse;

class HandleClaimEventPlayerRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        $playerId = $this->playerId();

        return app()->events()->update($eventId, function (Event $event) use ($playerId) {
            if ($this->request->get('unclaim') == 1) {
                $event->unclaim($playerId, $this->stringParameter('secret'), $this->stringParameter('admin'));

                return $this->eventJson($event);
            }

            $secret = $event->claim($playerId, $this->stringParameter('password'));

            return $this->eventJson($event, ['player' => $playerId->value, 'secret' => $secret]);
        });
    }
}
