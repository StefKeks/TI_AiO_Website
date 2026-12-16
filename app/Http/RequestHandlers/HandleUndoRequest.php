<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Commands\UndoLastPick;
use App\Http\ChangesDrafts;
use App\Http\HttpResponse;
use App\Http\JsonResponse;
use App\Push\TurnNotifier;

class HandleUndoRequest extends DraftRequestHandler implements ChangesDrafts
{
    public function handle(): HttpResponse
    {
        $draft = $this->loadDraftByUrlId();

        if ($draft == null) {
            return $this->error('Draft not found', 404);
        }

        $adminSecret = $this->request->get('admin');

        if (! $draft->secrets->checkTableAdminSecret($adminSecret)) {
            return $this->error('Only the admin can undo picks', 403);
        }

        $before = $draft->currentPlayerId?->value;
        dispatch(new UndoLastPick($draft));
        app()->afterResponse(fn () => (new TurnNotifier($draft))->draftChanged($before));

        return new JsonResponse([
            'draft' => $draft->toArray(),
            'success' => true,
        ]);
    }
}