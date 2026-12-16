<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Draft\Exceptions\DraftRepositoryException;
use App\Draft\Secrets;
use App\Event\Event;
use App\Event\EventException;
use App\Event\EventPlayer;
use App\Http\ChangesDrafts;
use App\Http\HttpResponse;

/**
 * Makes a player admin of their own table, or takes that away again. Only the organiser can do this.
 * Works from both the event and the draft page, and keeps the two of them the same.
 */
class HandleTableAdminRequest extends EventRequestHandler implements ChangesDrafts
{
    protected function handleEvent(string $eventId): HttpResponse
    {
        if ($eventId != '') {
            return app()->events()->update($eventId, fn (Event $event) => $this->eventJson($this->changeEvent($event)));
        }

        $draft = $this->draft($this->stringParameter('draft'));
        if ($draft->eventId != null) {
            app()->events()->update($draft->eventId, fn (Event $event) => $this->changeEvent($event));

            return $this->draftJson($this->draft($draft->id));
        }
        $this->changeDraft($draft);

        return $this->draftJson($draft);
    }

    private function changeEvent(Event $event): Event
    {
        $player = $event->players[$this->playerId()->value] ?? throw EventException::invalid(t('Player not found'));
        $atThisTable = array_filter($event->players, fn (EventPlayer $p) => $p->table == $player->table);

        $this->change($event->secrets, array_keys($atThisTable));

        foreach ($event->tables as $table) {
            if ($table->number == $player->table && $table->isOpen()) {
                $this->changeDraft($this->draft($table->draftId));
            }
        }

        return $event;
    }

    private function changeDraft(Draft $draft): void
    {
        if (! isset($draft->players[$this->playerId()->value])) {
            throw EventException::invalid(t('Player not found'));
        }
        $this->change($draft->secrets, array_keys($draft->players));
        app()->repository->save($draft);
    }

    /** @param array<string> $atThisTable player ids */
    private function change(Secrets $secrets, array $atThisTable): void
    {
        if (! $secrets->checkAdminSecret($this->stringParameter('admin'))) {
            throw new EventException(t('Only the organiser can choose admins'), 403);
        }

        $isAdmin = $this->stringParameter('table_admin') == '1';
        $others = array_diff(array_intersect($secrets->tableAdmins, $atThisTable), [$this->playerId()->value]);
        if (! $isAdmin && $secrets->isTableAdmin($this->playerId()) && empty($others)) {
            throw EventException::invalid(t('This table needs at least one admin. Choose someone else first.'));
        }

        $secrets->setTableAdmin($this->playerId(), $isAdmin);
    }

    private function draft(string $id): Draft
    {
        try {
            return app()->repository->load($id);
        } catch (DraftRepositoryException) {
            throw new EventException(t('Draft not found'), 404);
        }
    }

    private function draftJson(Draft $draft): HttpResponse
    {
        return $this->json(['draft' => $draft->toArray(), 'success' => true]);
    }
}