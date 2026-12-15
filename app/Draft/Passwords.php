<?php

declare(strict_types=1);

namespace App\Draft;

/**
 * Passwords chosen by whoever creates the draft. These are optional, and saved as plain text.
 * They're kept out of Settings, because those are visible to everyone.
 */
class Passwords
{
    public function __construct(
        private readonly ?string $admin = null,
        /** @var array<string> $players passwords by player name */
        private readonly array $players = [],
    ) {
    }

    /**
     * @param array<string, string> $playerNames names by player id
     */
    public function createSecrets(array $playerNames): Secrets
    {
        $passwords = array_map(fn (string $name) => $this->players[$name] ?? '', $playerNames);

        return new Secrets(
            $this->admin ?: Secrets::generateSecret(),
            [],
            array_filter($passwords, fn (string $password) => $password !== ''),
        );
    }
}
