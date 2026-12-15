<?php

declare(strict_types=1);

namespace App\Event;

/**
 * Saves events next to the (local) drafts. Files are locked while they're being changed,
 * because a lot of people might be voting at the same time.
 */
class EventRepository
{
    public function __construct()
    {
        if (env('STORAGE') == 'spaces') {
            throw new EventException('Multiple tables and ban votes only work with STORAGE="local"', 500);
        }
    }

    private function path(string $id): string
    {
        // ids come straight from the request, so make sure they can't point to another file
        if (! preg_match('/^\d{8}_[0-9a-f]{16}$/D', $id)) {
            throw EventException::notFound();
        }

        return env('STORAGE_PATH') . '/event_' . $id . '.json';
    }

    public function create(Event $event): void
    {
        if (file_put_contents($this->path($event->id), $event->toFileContent(), LOCK_EX) === false) {
            throw new EventException('Could not save event', 500);
        }
    }

    public function load(string $id): Event
    {
        $file = $this->open($id, 'r', LOCK_SH);

        try {
            return $this->read($file);
        } finally {
            fclose($file);
        }
    }

    /**
     * Load, change and save an event, without anyone else changing it in the meantime.
     * Nothing is saved if the callback throws an exception.
     *
     * @template T
     * @param callable(Event): T $change
     * @return T
     */
    public function update(string $id, callable $change): mixed
    {
        $file = $this->open($id, 'r+', LOCK_EX);

        try {
            $event = $this->read($file);
            $result = $change($event);
            $content = $event->toFileContent();

            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $content);
            fflush($file);

            return $result;
        } finally {
            fclose($file);
        }
    }

    /** @return array<string> ids of events that haven't changed since the given unix timestamp */
    public function unchangedSince(int $timestamp): array
    {
        $paths = array_filter(
            glob(env('STORAGE_PATH') . '/event_*.json') ?: [],
            fn (string $path) => filemtime($path) < $timestamp,
        );

        return array_values(array_map(fn (string $path) => substr(basename($path, '.json'), strlen('event_')), $paths));
    }

    public function delete(string $id): void
    {
        unlink($this->path($id));
    }

    /** @return resource */
    private function open(string $id, string $mode, int $lock)
    {
        $path = $this->path($id);
        if (! file_exists($path)) {
            throw EventException::notFound();
        }

        $file = fopen($path, $mode);
        if ($file === false || ! flock($file, $lock)) {
            throw new EventException('Could not open event', 500);
        }

        return $file;
    }

    /** @param resource $file */
    private function read($file): Event
    {
        return Event::fromJson(json_decode(stream_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
    }
}
