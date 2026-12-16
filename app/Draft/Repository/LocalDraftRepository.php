<?php

declare(strict_types=1);

namespace App\Draft\Repository;

use App\Draft\Draft;
use App\Draft\Exceptions\DraftRepositoryException;

class LocalDraftRepository implements DraftRepository
{
    private readonly string $storagePath;

    public function __construct()
    {
        $this->storagePath = env('STORAGE_PATH');
    }

    private function pathToDraft(string $draftId)
    {
        // ids come straight from the request, so make sure they can't point to another file
        if (! preg_match('/^[A-Za-z0-9_-]+$/D', $draftId)) {
            throw DraftRepositoryException::notFound($draftId);
        }

        return $this->storagePath . '/' . 'draft_' . $draftId . '.json';
    }

    public function load(string $id): Draft
    {
        $path = $this->pathToDraft($id);

        if(! file_exists($path)) {
            throw DraftRepositoryException::notFound($id);
        }

        // pages load drafts all the time, so make sure not to read one that's only been saved halfway
        $file = fopen($path, 'r');
        flock($file, LOCK_SH);
        $rawDraft = json_decode(stream_get_contents($file), true);
        fclose($file);

        return Draft::fromJson($rawDraft);
    }

    /**
     * Only one request at a time can change drafts, the others wait until this one is done (a few milliseconds).
     *
     * @return resource close it to let the next one continue
     */
    public function lock()
    {
        $file = fopen($this->storagePath . '/drafts.lock', 'c');
        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new \Exception('Could not open the draft');
        }

        return $file;
    }

    public function save(Draft $draft): void
    {
        file_put_contents($this->pathToDraft($draft->id), $draft->toFileContent(), LOCK_EX);
    }

    public function exists(string $id): bool
    {
        return file_exists($this->pathToDraft($id));
    }

    /** Unix timestamp */
    public function lastChange(string $id): int
    {
        return (int) filemtime($this->pathToDraft($id));
    }

    /** @return array<string> */
    public function allIds(): array
    {
        return array_map(
            fn (string $path) => substr(basename($path, '.json'), strlen('draft_')),
            glob($this->storagePath . '/draft_*.json') ?: [],
        );
    }

    public function delete(string $id): void
    {
        unlink($this->pathToDraft($id));
    }
}