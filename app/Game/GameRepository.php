<?php

declare(strict_types=1);

namespace App\Game;

/**
 * Saves games next to the (local) drafts. Files are locked while they're being changed,
 * because everyone might be scoring objectives at the same time.
 */
class GameRepository
{
    private function path(string $id): string
    {
        // ids come straight from the request, so make sure they can't point to another file
        if (! preg_match('/^[\w-]+$/D', $id)) {
            throw GameException::notFound();
        }

        return env('STORAGE_PATH') . '/game_' . $id . '.json';
    }

    public function exists(string $id): bool
    {
        return file_exists($this->path($id));
    }

    public function create(Game $game): void
    {
        if (env('STORAGE') == 'spaces') {
            throw new GameException('The game tracker only works with STORAGE="local"', 500);
        }

        // x: fails if the file exists, so two people can't both start the game
        $file = @fopen($this->path($game->id), 'x');
        if ($file === false) {
            throw $this->exists($game->id)
                ? new GameException('This game has already been started', 409)
                : new GameException('Could not save the game', 500);
        }

        flock($file, LOCK_EX);
        fwrite($file, $game->toFileContent());
        fclose($file);
    }

    public function load(string $id): Game
    {
        $file = $this->open($id, 'r', LOCK_SH);

        try {
            return $this->read($file);
        } finally {
            fclose($file);
        }
    }

    /**
     * Load, change and save a game, without anyone else changing it in the meantime.
     * Nothing is saved if the callback throws an exception.
     *
     * @param callable(Game): mixed $change
     */
    public function update(string $id, callable $change): Game
    {
        $file = $this->open($id, 'r+', LOCK_EX);

        try {
            $game = $this->read($file);
            $change($game);
            $content = $game->toFileContent();

            rewind($file);
            ftruncate($file, 0);
            fwrite($file, $content);
            fflush($file);

            return $game;
        } finally {
            fclose($file);
        }
    }

    /** Unix timestamp, 0 if there is no game */
    public function lastChange(string $id): int
    {
        return $this->exists($id) ? (int) filemtime($this->path($id)) : 0;
    }

    public function delete(string $id): void
    {
        if ($this->exists($id)) {
            unlink($this->path($id));
        }
    }

    /** @return resource */
    private function open(string $id, string $mode, int $lock)
    {
        if (! $this->exists($id)) {
            throw GameException::notFound();
        }

        $file = fopen($this->path($id), $mode);
        if ($file === false || ! flock($file, $lock)) {
            throw new GameException('Could not open the game', 500);
        }

        return $file;
    }

    /** @param resource $file */
    private function read($file): Game
    {
        return Game::fromJson(json_decode(stream_get_contents($file), true, flags: JSON_THROW_ON_ERROR));
    }
}