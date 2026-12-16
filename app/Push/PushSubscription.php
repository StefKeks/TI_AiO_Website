<?php

declare(strict_types=1);

namespace App\Push;

/** Where notifications for one browser have to be sent */
final class PushSubscription
{
    /** The browser chooses the address, so make sure it can't make this server send requests to just anyone */
    private const HOSTS = [
        'fcm.googleapis.com',
        'jmt17.google.com',
        'updates.push.services.mozilla.com',
        'web.push.apple.com',
        '*.push.services.mozilla.com',
        '*.notify.windows.com',
        '*.push.apple.com',
    ];

    public function __construct(
        public readonly string $endpoint,
        /** Of the browser, 65 bytes */
        public readonly string $publicKey,
        /** 16 bytes */
        public readonly string $secret,
    ) {
        if (! self::isPushService($endpoint) || ! EcKey::isPublicKey($publicKey) || strlen($secret) != 16) {
            throw new PushException('This browser isn\'t supported');
        }
    }

    public static function fromText(string $endpoint, string $publicKey, string $secret): self
    {
        return new self($endpoint, Base64Url::decode($publicKey), Base64Url::decode($secret));
    }

    private static function isPushService(string $endpoint): bool
    {
        $parts = parse_url($endpoint);
        if (
            ! is_array($parts) || strlen($endpoint) > 1000 || preg_match('/[^\x21-\x7E]/', $endpoint)
            || ($parts['scheme'] ?? '') != 'https' || isset($parts['port']) || isset($parts['user'])
        ) {
            return false;
        }

        return array_any(self::HOSTS, function (string $host) use ($parts) {
            $actual = strtolower($parts['host'] ?? '');

            return $host[0] == '*' ? str_ends_with($actual, substr($host, 1)) : $actual === $host;
        });
    }

    /** @return string scheme and host */
    public function origin(): string
    {
        return 'https://' . parse_url($this->endpoint, PHP_URL_HOST);
    }

    /** @return array<string, string> */
    public function toArray(): array
    {
        return [
            'endpoint' => $this->endpoint,
            'key' => Base64Url::encode($this->publicKey),
            'secret' => Base64Url::encode($this->secret),
        ];
    }

    public static function fromArray(array $data): self
    {
        return self::fromText($data['endpoint'], $data['key'], $data['secret']);
    }
}