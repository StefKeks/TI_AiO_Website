<?php

declare(strict_types=1);

namespace App\Draft\Commands;

use App\Draft\Repository\LocalDraftRepository;
use App\Event\EventTable;
use App\Push\PushRepository;
use App\Shared\Command;
use App\Stats\DraftRecord;
use App\Stats\RecordArchive;

/**
 * Deletes drafts and events that nobody has touched for a while, including the passwords in them.
 * Completed drafts are still counted in the statistics.
 */
class CleanUpDrafts implements Command
{
    public function __construct(
        private readonly LocalDraftRepository $drafts,
        private readonly int $daysToKeep,
    ) {
    }

    /** @return int number of deleted drafts */
    public function handle(): int
    {
        $deleteBefore = time() - $this->daysToKeep * 24 * 60 * 60;
        $archive = new RecordArchive();
        $deleted = 0;

        foreach ($this->drafts->allIds() as $id) {
            if (max($this->drafts->lastChange($id), app()->games()->lastChange($id)) >= $deleteBefore) {
                continue;
            }

            try {
                $draft = $this->drafts->load($id);
            } catch (\Throwable) {
                // not something this version can read, so leave it alone
                continue;
            }

            if ($draft->isDone) {
                $archive->add(DraftRecord::fromDraft($draft));
            }
            $this->drafts->delete($id);
            app()->games()->delete($id);
            (new PushRepository())->delete($id);
            $deleted++;
        }

        foreach (app()->events()->unchangedSince($deleteBefore) as $id) {
            $tables = app()->events()->load($id)->tables;
            if (! array_any($tables, fn (EventTable $t) => $t->isOpen() && $this->drafts->exists($t->draftId))) {
                app()->events()->delete($id);
            }
        }

        return $deleted;
    }
}
