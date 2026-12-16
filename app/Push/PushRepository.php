<?php

declare(strict_types=1);

namespace App\Push;

use App\Draft\PlayerId;
use App\Draft\Secrets;

/**
 * Remembers which devices want to know when it's their player's turn, in one file per draft.
 */
final class PushRepository
{
    /** The oldest ones are forgotten first */
    private const MAX_DEVICES = 5;

    private function path(string $draftId): string
    {
        // ids come straight from the request, so make sure they can't point to another file
        if (! preg_match('/^[\w-]+$/D', $draftId)) {
            throw new PushException('Draft not found');
        }

        return env('STORAGE_PATH') . '/push_' . $draftId . '.json';
    }

    public function add(string $draftId, string $playerSecret, PushSubscription $device): void
    {
        $owner = self::owner($playerSecret);
        $this->change($draftId, function (array $devices) use ($owner, $device): array {
            $others = $this->without($devices, $device->endpoint);
            $mine = array_filter($others, fn (array $d) => $d['owner'] === $owner);
            $tooMany = array_slice(array_keys($mine), 0, max(0, count($mine) - self::MAX_DEVICES + 1));

            return [...array_diff_key($others, array_flip($tooMany)), ['owner' => $owner, ...$device->toArray()]];
        });
    }

    public function remove(string $draftId, string $endpoint): void
    {
        if (file_exists($this->path($draftId))) {
            $this->change($draftId, fn (array $devices) => $this->without($devices, $endpoint));
        }
    }

    /** @return array<PushSubscription> */
    public function devicesOf(string $draftId, PlayerId $player, Secrets $secrets): array
    {
        $secret = $secrets->secretById($player);
        if ($secret == null || ! file_exists($this->path($draftId))) {
            return [];
        }
        // if someone else has claimed this name in the meantime, the passkey is a different one
        $mine = array_filter(
            $this->change($draftId, fn (array $devices) => $devices),
            fn (array $d) => $d['owner'] === self::owner($secret),
        );

        return array_map(PushSubscription::fromArray(...), array_values($mine));
    }

    public function delete(string $draftId): void
    {
        if (file_exists($this->path($draftId))) {
            unlink($this->path($draftId));
        }
    }

    /** Enough to recognise a passkey, without saving it again */
    private static function owner(string $playerSecret): string
    {
        return hash('sha256', $playerSecret);
    }

    private function without(array $devices, string $endpoint): array
    {
        return array_values(array_filter($devices, fn (array $d) => $d['endpoint'] !== $endpoint));
    }

    /**
     * @param callable(array): array $change
     *
     * @return array the new list
     */
    private function change(string $draftId, callable $change): array
    {
        $file = @fopen($this->path($draftId), 'c+');
        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new PushException('Could not save this');
        }

        try {
            $old = json_decode((string) stream_get_contents($file), true) ?? [];
            $new = $change($old);
            if ($new !== $old) {
                rewind($file);
                ftruncate($file, 0);
                fwrite($file, json_encode($new, JSON_THROW_ON_ERROR));
                fflush($file);
            }

            return $new;
        } finally {
            fclose($file);
        }
    }
}