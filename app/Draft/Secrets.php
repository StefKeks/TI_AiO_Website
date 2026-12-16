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
    private const TABLE_ADMINS_KEY = 'table_admins';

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
        /**
         * Players who can do the same as the admin, but only at their own table
         *
         * @var array<string> $tableAdmins player ids
         */
        public array $tableAdmins = [],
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
        if (! empty($this->tableAdmins)) {
            $data[self::TABLE_ADMINS_KEY] = $this->tableAdmins;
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

    /** Whether this is the passkey of whoever created the draft or event */
    public function checkAdminSecret(?string $secret): bool {
        if ($secret == null) {
            return false;
        }

        return $secret === $this->adminSecret;
    }

    /** Whether this is the passkey of the admin, or of a player who was made admin of this table */
    public function checkTableAdminSecret(?string $secret): bool
    {
        if ($this->checkAdminSecret($secret)) {
            return true;
        }
        $playerId = $secret != null ? $this->playerIdBySecret($secret) : null;

        return $playerId != null && $this->isTableAdmin($playerId);
    }

    public function isTableAdmin(PlayerId $id): bool
    {
        return in_array($id->value, $this->tableAdmins, true);
    }

    public function setTableAdmin(PlayerId $id, bool $isAdmin): void
    {
        $others = array_values(array_diff($this->tableAdmins, [$id->value]));
        $this->tableAdmins = $isAdmin ? [...$others, $id->value] : $others;
    }

    public function playerIdBySecret(string $secret): ?PlayerId {
        foreach($this->playerSecrets as $key => $playerSecret) {
            if ($playerSecret === $secret) {
                return PlayerId::fromString($key);
            }
        }

        return null;
    }

    public function checkPlayerSecret(PlayerId $id, ?string $secret): bool {
        if ($secret == null) {
            return false;
        }

        return isset($this->playerSecrets[$id->value]) && $secret === $this->playerSecrets[$id->value];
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
                fn (string $key) => ! in_array($key, [self::ADMIN_SECRET_KEY, self::PASSWORDS_KEY, self::TABLE_ADMINS_KEY]),
                ARRAY_FILTER_USE_KEY,
            ),
            $data[self::PASSWORDS_KEY] ?? [],
            $data[self::TABLE_ADMINS_KEY] ?? [],
        );
    }
}