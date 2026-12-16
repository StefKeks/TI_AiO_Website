<?php

declare(strict_types=1);

namespace App\Push;

/**
 * A pair of keys on the curve P-256, which is what all browsers use for notifications.
 * OpenSSL only understands PEM files, so this adds the part that's always the same.
 */
final class EcKey
{
    private const PUBLIC_KEY_START = '3059301306072a8648ce3d020106082a8648ce3d030107034200';
    private const PRIVATE_KEY_START = '30770201010420';
    private const PRIVATE_KEY_MIDDLE = 'a00a06082a8648ce3d030107a144034200';

    public function __construct(
        /** 65 bytes: 4, x and y */
        public readonly string $public,
        /** 32 bytes */
        public readonly string $private,
    ) {
        if (! self::isPublicKey($public) || strlen($private) != 32) {
            throw new PushException('Invalid key');
        }
    }

    public static function generate(): self
    {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        $details = $key !== false ? openssl_pkey_get_details($key) : false;
        if ($details === false) {
            throw new PushException('Could not create a key: ' . openssl_error_string());
        }
        $pad = fn (string $number) => str_pad($number, 32, "\0", STR_PAD_LEFT);

        return new self("\x04" . $pad($details['ec']['x']) . $pad($details['ec']['y']), $pad($details['ec']['d']));
    }

    public static function isPublicKey(string $bytes): bool
    {
        return strlen($bytes) == 65 && $bytes[0] == "\x04";
    }

    /** Secret that only the owners of both keys can work out */
    public function sharedSecret(string $otherPublicKey): string
    {
        $other = openssl_pkey_get_public(self::pem('PUBLIC KEY', hex2bin(self::PUBLIC_KEY_START) . $otherPublicKey));
        $secret = $other !== false ? openssl_pkey_derive($other, $this->privatePem()) : false;
        if ($secret === false) {
            throw new PushException('Invalid key');
        }

        return str_pad($secret, 32, "\0", STR_PAD_LEFT);
    }

    /** @return string 64 bytes */
    public function sign(string $text): string
    {
        if (! openssl_sign($text, $signature, $this->privatePem(), OPENSSL_ALGO_SHA256)) {
            throw new PushException('Could not sign');
        }

        // OpenSSL writes two numbers with their lengths in front, but browsers expect them to have 32 bytes each
        $position = 2;
        $numbers = '';
        for ($i = 0; $i < 2; $i++) {
            $length = ord($signature[$position + 1]);
            $number = ltrim(substr($signature, $position + 2, $length), "\0");
            $numbers .= str_pad($number, 32, "\0", STR_PAD_LEFT);
            $position += 2 + $length;
        }

        return $numbers;
    }

    private function privatePem(): string
    {
        return self::pem('EC PRIVATE KEY', hex2bin(self::PRIVATE_KEY_START) . $this->private . hex2bin(self::PRIVATE_KEY_MIDDLE) . $this->public);
    }

    private static function pem(string $type, string $bytes): string
    {
        return "-----BEGIN $type-----\n" . chunk_split(base64_encode($bytes), 64, "\n") . "-----END $type-----\n";
    }
}