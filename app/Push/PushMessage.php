<?php

declare(strict_types=1);

namespace App\Push;

/**
 * Encrypts a notification, so that only the browser it's for can read it, and not the company that delivers it.
 * See RFC 8291 (message encryption for web push) and RFC 8188 (aes128gcm).
 */
final class PushMessage
{
    private const RECORD_SIZE = 4096;

    /**
     * @param ?EcKey $key only used for this message, as well as the salt
     */
    public static function encrypt(string $text, PushSubscription $to, ?EcKey $key = null, ?string $salt = null): string
    {
        $key ??= EcKey::generate();
        $salt ??= random_bytes(16);

        $secret = hash_hkdf(
            'sha256',
            $key->sharedSecret($to->publicKey),
            32,
            "WebPush: info\0" . $to->publicKey . $key->public,
            $to->secret,
        );
        $encrypted = openssl_encrypt(
            // the byte says that this is the only part
            $text . "\x02",
            'aes-128-gcm',
            hash_hkdf('sha256', $secret, 16, "Content-Encoding: aes128gcm\0", $salt),
            OPENSSL_RAW_DATA,
            hash_hkdf('sha256', $secret, 12, "Content-Encoding: nonce\0", $salt),
            $tag,
        );
        if ($encrypted === false) {
            throw new PushException('Could not encrypt');
        }

        return $salt . pack('N', self::RECORD_SIZE) . chr(strlen($key->public)) . $key->public . $encrypted . $tag;
    }
}