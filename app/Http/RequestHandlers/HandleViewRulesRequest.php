<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Exceptions\DraftRepositoryException;
use App\Http\HttpResponse;

/** The rules overview on its own page. With ?draft=, it shows what's used in that draft. */
class HandleViewRulesRequest extends DraftRequestHandler
{
    public function handle(): HttpResponse
    {
        try {
            $draft = $this->request->get('draft') == null ? null : $this->loadDraftByUrlId('draft');
        } catch (DraftRepositoryException) {
            // the draft might have been removed, the rules are still the same
            $draft = null;
        }

        return $this->html('templates/rules-page.php', ['draft' => $draft]);
    }
}