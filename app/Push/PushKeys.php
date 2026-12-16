<?php

declare(strict_types=1);

namespace App\Push;

/**
 * The key that proves to browsers that a notification comes from this website.
 * Created when it's needed for the first time, and saved next to the drafts.
 */
final class PushKeys
{
    /** Notifications need a few things that not every server has, the rest of the site works without them */
    public static function isSupported(): bool
    {
        return env('STORAGE', 'local') != 'spaces'
            && function_exists('openssl_pkey_derive')
            && function_exists('curl_multi_init');
    }

    /** @return ?string for the browser, null if this server can't send notifications */
    public static function publicKey(): ?string
    {
        try {
            return self::isSupported() ? Base64Url::encode(self::load()->public) : null;
        } catch (\Throwable $e) {
            error_log('No notifications: ' . $e->getMessage());

            return null;
        }
    }

    public static function load(): EcKey
    {
        $path = env('STORAGE_PATH') . '/push_keys.json';
        $file = @fopen($path, 'c+');
        if ($file === false || ! flock($file, LOCK_EX)) {
            throw new PushException('Could not open ' . $path);
        }

        try {
            $saved = json_decode((string) stream_get_contents($file), true);
            if (is_array($saved)) {
                return new EcKey(Base64Url::decode($saved['public']), Base64Url::decode($saved['private']));
            }

            $key = EcKey::generate();
            fwrite($file, json_encode([
                'public' => Base64Url::encode($key->public),
                'private' => Base64Url::encode($key->private),
            ], JSON_THROW_ON_ERROR));
            fflush($file);

            return $key;
        } finally {
            fclose($file);
        }
    }
}