<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Event\Commands\OpenTables;
use App\Event\Event;
use App\Http\HttpResponse;

/**
 * Locks in who sits at a table, or takes that back. The vote or the draft starts with the last table.
 */
class HandleLockTablesRequest extends EventRequestHandler
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        return app()->events()->update($eventId, function (Event $event) {
            $table = $this->stringParameter('table');
            $event->lockTables(
                $table == '' ? null : (int) $table,
                $this->stringParameter('locked') != '0',
                $this->stringParameter('admin'),
            );
            // only if there's nothing to ban
            dispatch(new OpenTables($event));

            return $this->eventJson($event);
        });
    }
}