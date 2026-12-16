<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Draft\Exceptions\DraftRepositoryException;
use App\Event\EventException;
use App\Http\RequestHandler;

abstract class DraftRequestHandler extends RequestHandler
{
    public function loadDraftByUrlId($urlKey = 'id'): ?Draft
    {
        try {
            return  app()->repository->load($this->request->get($urlKey));
        } catch (DraftRepositoryException $e) {
            return null;
        }
    }

    /** Whether other tables draft from the same slices and factions */
    protected function sharesOptionsWithOtherTables(Draft $draft): bool
    {
        if ($draft->eventId == null) {
            return false;
        }

        try {
            return count(app()->events()->load($draft->eventId)->tables) > 1;
        } catch (EventException) {
            return false;
        }
    }
}