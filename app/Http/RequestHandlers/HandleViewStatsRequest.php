<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Repository\LocalDraftRepository;
use App\Http\HttpResponse;
use App\Http\RequestHandler;
use App\Stats\RecordArchive;
use App\Stats\Statistics;

class HandleViewStatsRequest extends RequestHandler
{
    public function handle(): HttpResponse
    {
        $drafts = app()->repository;
        $records = $drafts instanceof LocalDraftRepository ? (new RecordArchive())->withCurrentDrafts($drafts) : [];

        return $this->html('templates/stats.php', ['stats' => new Statistics($records)]);
    }
}
