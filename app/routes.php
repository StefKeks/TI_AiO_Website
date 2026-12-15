<?php

declare(strict_types=1);

return [
    '/' => App\Http\RequestHandlers\HandleViewFormRequest::class,
    '/d/{id}' => App\Http\RequestHandlers\HandleViewDraftRequest::class,
    '/api/generate' => App\Http\RequestHandlers\HandleGenerateDraftRequest::class,
    '/api/regenerate' => App\Http\RequestHandlers\HandleRegenerateDraftRequest::class,
    '/api/pick' => App\Http\RequestHandlers\HandlePickRequest::class,
    '/api/claim' => App\Http\RequestHandlers\HandleClaimOrUnclaimPlayerRequest::class,
    '/api/restore' => App\Http\RequestHandlers\HandleRestoreClaimRequest::class,
    '/api/undo' => App\Http\RequestHandlers\HandleUndoRequest::class,
    '/e/{event}' => App\Http\RequestHandlers\HandleViewEventRequest::class,
    '/e/{event}/overview' => App\Http\RequestHandlers\HandleViewOverviewRequest::class,
    '/stats' => App\Http\RequestHandlers\HandleViewStatsRequest::class,
    '/api/event/claim' => App\Http\RequestHandlers\HandleClaimEventPlayerRequest::class,
    '/api/event/vote' => App\Http\RequestHandlers\HandleVoteRequest::class,
    '/api/event/close' => App\Http\RequestHandlers\HandleCloseVotingRequest::class,
    '/api/event/restore' => App\Http\RequestHandlers\HandleRestoreEventSessionRequest::class,
    '/api/event/{event}' => App\Http\RequestHandlers\HandleGetEventRequest::class,
    '/api/event/{event}/overview' => App\Http\RequestHandlers\HandleGetOverviewRequest::class,
    '/api/draft/{id}' => App\Http\RequestHandlers\HandleGetDraftRequest::class,
];
