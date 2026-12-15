<?php

declare(strict_types=1);

namespace App\Draft;

/**
 * Contains and generates the player "passwords" (used to authenticate across devices)
 */
class Secrets
{
    private const ADMIN_SECRET_KEY = 'admin_pass';
    private const PASSWORDS_KEY = 'player_passwords';

    public function __construct(
        public readonly string $adminSecret,
        /**
         * @var array<string, string> $playerSecrets
         */
      public array $playerSecrets = [],
        /**
         * Chosen by players when they claim their name, so they can log in again. Saved as plain text.
         *
         * @var array<string, string> $playerPasswords
         */
        public array $playerPasswords = [],
    ) {
    }

    public function toArray(): array
    {
        $data = [
            self::ADMIN_SECRET_KEY => $this->adminSecret,
            ...$this->playerSecrets,
        ];

        if (! empty($this->playerPasswords)) {
            $data[self::PASSWORDS_KEY] = $this->playerPasswords;
        }

        return $data;
    }

    public static function generateSecret(): string
    {
        return bin2hex(random_bytes(8));
    }

    public function generateSecretForPlayer(PlayerId $playerId): string
    {
        $secret = self::generateSecret();
        $this->playerSecrets[$playerId->value] = $secret;

        return $secret;
    }

    public function removeSecretForPlayer(PlayerId $playerId): void
    {
        unset($this->playerSecrets[$playerId->value]);
        unset($this->playerPasswords[$playerId->value]);
    }

    public function secretById(PlayerId $playerId): ?string
    {
        return $this->playerSecrets[$playerId->value] ?? null;
    }

    public function checkAdminSecret(?string $secret): bool {
        if ($secret == null) {
            return false;
        }

        return $secret == $this->adminSecret;
    }

    public function playerIdBySecret(string $secret): ?PlayerId {
        foreach($this->playerSecrets as $key => $playerSecret) {
            if ($playerSecret == $secret) {
                return PlayerId::fromString($key);
            }
        }

        return null;
    }

    public function checkPlayerSecret(PlayerId $id, ?string $secret): bool {
        if ($secret == null) {
            return false;
        }

        return isset($this->playerSecrets[$id->value]) && $secret == $this->playerSecrets[$id->value];
    }

    public function setPassword(PlayerId $id, ?string $password): void
    {
        $password = trim((string) $password);
        if ($password !== '') {
            $this->playerPasswords[$id->value] = $password;
        }
    }

    public function hasPassword(PlayerId $id): bool
    {
        return isset($this->playerPasswords[$id->value]);
    }

    /** Always true for players without a password */
    public function checkPassword(PlayerId $id, ?string $password): bool
    {
        return ! $this->hasPassword($id) || trim((string) $password) === $this->playerPasswords[$id->value];
    }

    public static function fromJson($data): self
    {
        return new self(
            $data[self::ADMIN_SECRET_KEY],
            array_filter(
                $data,
                fn (string $key) => ! in_array($key, [self::ADMIN_SECRET_KEY, self::PASSWORDS_KEY]),
                ARRAY_FILTER_USE_KEY,
            ),
            $data[self::PASSWORDS_KEY] ?? [],
        );
    }
}