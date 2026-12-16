<?php

declare(strict_types=1);

namespace App\Push;

/** How browsers write keys: like base64, but safe in links and without padding */
final class Base64Url
{
    public static function encode(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /** @return string empty if it's not valid */
    public static function decode(string $text): string
    {
        return (string) base64_decode(strtr($text, '-_', '+/'), true);
    }
}