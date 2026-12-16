<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\Commands\OpenTables;
use App\Event\Event;
use App\Event\EventException;
use App\Event\VoteScope;
use App\Http\HttpResponse;

class HandleCloseVotingRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        return app()->events()->update($eventId, function (Event $event) {
            $secret = $this->stringParameter('admin');

            if ($event->secrets->checkAdminSecret($secret)) {
                if ($event->isSeating()) {
                    throw EventException::invalid(t('Lock in the tables first'));
                }
                dispatch(new OpenTables($event, true));
            } else {
                $table = (int) $this->stringParameter('table');
                if (! $event->isAdminOf($table, $secret)) {
                    throw EventException::notAllowed();
                }
                if ($event->bans->scope == VoteScope::SHARED && count($event->tables) > 1) {
                    throw new EventException(t('All tables vote together, so only the organiser can close the vote'), 403);
                }
                if ($event->isSeating()) {
                    throw EventException::invalid(t('Lock in the tables first'));
                }
                dispatch(new OpenTables($event, true, $table));
            }

            return $this->eventJson($event);
        });
    }
}
