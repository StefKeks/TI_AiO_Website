<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Commands\RegenerateDraft;
use App\Event\Commands\RegenerateEvent;
use App\Event\EventException;
use App\Http\ChangesDrafts;
use App\Http\HttpResponse;

class HandleRegenerateDraftRequest extends DraftRequestHandler implements ChangesDrafts
{
    public function handle(): HttpResponse
    {
        $draft = $this->loadDraftByUrlId();

        if ($draft == null) {
            return $this->error('Draft not found', 404);
        }

        $adminSecret = $this->request->get('admin');

        if (! $draft->secrets->checkTableAdminSecret($adminSecret)) {
            return $this->error('Only the admin can regenerate', 403);
        }

        $slices = $this->request->get('slices', false) === 'true';
        $factions = $this->request->get('factions', false) === 'true';

        if (
            ($slices || $factions)
            && ! $draft->secrets->checkAdminSecret($adminSecret)
            && $this->sharesOptionsWithOtherTables($draft)
        ) {
            return $this->error('All tables have the same slices and factions, so only the organiser can change them', 403);
        }

        if ($draft->eventId != null && ($slices || $factions)) {
            // keep all tables the same, only the player order is different for each table
            try {
                dispatch(new RegenerateEvent($draft->eventId, $slices, $factions));
            } catch (EventException $e) {
                return $this->error($e->getMessage(), $e->getCode());
            }
            $draft = $this->loadDraftByUrlId();
            $slices = $factions = false;
        }

        dispatch(new RegenerateDraft(
            $draft,
            $slices,
            $factions,
            $this->request->get('order', false) === 'true',
        ));

        return $this->json([
            'draft' => $draft->toArray(),
        ]);
    }
}