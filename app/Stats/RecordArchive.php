<?php

declare(strict_types=1);

namespace App\Stats;

use App\Draft\Repository\LocalDraftRepository;

/**
 * Records of drafts that have been deleted, one per line
 */
class RecordArchive
{
    private function path(): string
    {
        return env('STORAGE_PATH') . '/history.jsonl';
    }

    public function add(DraftRecord $record): void
    {
        $line = json_encode($record->toArray(), JSON_THROW_ON_ERROR) . "\n";
        if (file_put_contents($this->path(), $line, FILE_APPEND | LOCK_EX) === false) {
            throw new \Exception('Could not save statistics');
        }
    }

    /** @return array<DraftRecord> */
    public function all(): array
    {
        if (! file_exists($this->path())) {
            return [];
        }

        return array_map(
            fn (string $line) => DraftRecord::fromJson(json_decode($line, true, flags: JSON_THROW_ON_ERROR)),
            file($this->path(), FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES),
        );
    }

    /**
     * Both deleted and current drafts, as long as they're completed
     *
     * @return array<DraftRecord>
     */
    public function withCurrentDrafts(LocalDraftRepository $drafts): array
    {
        $records = $this->all();

        foreach ($drafts->allIds() as $id) {
            try {
                $draft = $drafts->load($id);
                if ($draft->isDone) {
                    $records[] = DraftRecord::fromDraft($draft);
                }
            } catch (\Throwable) {
                // one broken draft shouldn't break the statistics
            }
        }

        return $records;
    }
}
