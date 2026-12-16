<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\EventException;
use App\Http\HttpResponse;

class HandleRestoreEventSessionRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        $event = app()->events()->load($eventId);
        $secret = trim($this->stringParameter('secret'));

        if ($event->secrets->checkAdminSecret($secret)) {
            return $this->eventJson($event, ['admin' => $secret]);
        }

        $playerId = $event->secrets->playerIdBySecret($secret)
            ?? throw new EventException(t('Nobody has that passkey'), 403);

        return $this->eventJson($event, ['player' => $playerId->value, 'secret' => $secret]);
    }
}
