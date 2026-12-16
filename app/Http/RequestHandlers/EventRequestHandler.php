<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\PlayerId;
use App\Event\Event;
use App\Event\EventException;
use App\Http\HttpResponse;
use App\Http\RequestHandler;

abstract class EventRequestHandler extends RequestHandler
{
    /** Whether errors are shown as a page, instead of json */
    protected bool $showErrorPage = false;

    public function handle(): HttpResponse
    {
        try {
            return $this->handleEvent($this->stringParameter('event'));
        } catch (EventException $e) {
            return $this->error($e->getMessage(), $e->getCode(), $this->showErrorPage);
        }
    }

    abstract protected function handleEvent(string $eventId): HttpResponse;

    protected function eventJson(Event $event, array $extra = []): HttpResponse
    {
        return $this->json([...$extra, 'event' => $event->toPublicArray(), 'success' => true]);
    }

    protected function stringParameter(string $key): string
    {
        $value = $this->request->get($key, '');

        return is_string($value) ? $value : '';
    }

    protected function playerId(): PlayerId
    {
        $id = $this->stringParameter('player');
        if (trim($id) == '') {
            throw EventException::invalid(t('Player not found'));
        }

        return PlayerId::fromString($id);
    }
}
