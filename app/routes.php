<?php

declare(strict_types=1);

return [
    '/' => App\Http\RequestHandlers\HandleViewFormRequest::class,
    '/d/{id}' => App\Http\RequestHandlers\HandleViewDraftRequest::class,
    '/d/{id}/game' => App\Http\RequestHandlers\HandleViewGameRequest::class,
    '/d/{id}/components' => App\Http\RequestHandlers\HandleViewComponentsRequest::class,
    '/rules' => App\Http\RequestHandlers\HandleViewRulesRequest::class,
    '/api/game/{id}' => App\Http\RequestHandlers\HandleGetGameRequest::class,
    '/api/game/{id}/start' => App\Http\RequestHandlers\HandleStartGameRequest::class,
    '/api/game/{id}/action' => App\Http\RequestHandlers\HandleGameActionRequest::class,
    '/api/game/{id}/delete' => App\Http\RequestHandlers\HandleDeleteGameRequest::class,
    '/api/generate' => App\Http\RequestHandlers\HandleGenerateDraftRequest::class,
    '/api/regenerate' => App\Http\RequestHandlers\HandleRegenerateDraftRequest::class,
    '/api/pick' => App\Http\RequestHandlers\HandlePickRequest::class,
    '/api/claim' => App\Http\RequestHandlers\HandleClaimOrUnclaimPlayerRequest::class,
    '/api/restore' => App\Http\RequestHandlers\HandleRestoreClaimRequest::class,
    '/api/table-admin' => App\Http\RequestHandlers\HandleTableAdminRequest::class,
    '/api/keleres' => App\Http\RequestHandlers\HandleKeleresHomeRequest::class,
    '/api/undo' => App\Http\RequestHandlers\HandleUndoRequest::class,
    '/api/push' => App\Http\RequestHandlers\HandlePushRequest::class,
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
