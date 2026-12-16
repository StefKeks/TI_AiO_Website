<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\PlayerId;
use App\Event\Event;
use App\Event\EventException;
use App\Http\HttpResponse;

/**
 * Lets two players at different tables trade places, before the tables are locked in
 */
class HandleSwapPlayersRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        $playerId = $this->playerId();
        $otherId = trim($this->stringParameter('other'));
        if ($otherId == '') {
            throw EventException::invalid(t('Player not found'));
        }

        return app()->events()->update($eventId, function (Event $event) use ($playerId, $otherId) {
            $event->swapPlayers(
                $playerId,
                PlayerId::fromString($otherId),
                (int) $this->stringParameter('table'),
                (int) $this->stringParameter('other_table'),
                $this->stringParameter('admin'),
            );

            return $this->eventJson($event);
        });
    }
}