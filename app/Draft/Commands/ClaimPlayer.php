<?php

declare(strict_types=1);

namespace App\Draft\Commands;

use App\Draft\Draft;
use App\Draft\Exceptions\InvalidClaimException;
use App\Draft\PlayerId;
use App\Shared\Command;

class ClaimPlayer implements Command
{
    public function __construct(
        public Draft $draft,
        public PlayerId $playerId,
        public ?string $password = null,
    )
    {
    }

    public function handle(): string
    {
        $player = $this->draft->playerById($this->playerId);
        $secrets = $this->draft->secrets;

        if (! $secrets->checkPassword($this->playerId, $this->password)) {
            throw InvalidClaimException::wrongPassword();
        }

        // the password also works to continue on another device
        $existingSecret = $secrets->secretById($this->playerId);
        if ($player->claimed && $secrets->hasPassword($this->playerId) && $existingSecret != null) {
            return $existingSecret;
        }

        $this->draft->updatePlayerData($player->claim());
        $secret = $secrets->generateSecretForPlayer($this->playerId);
        $secrets->setPassword($this->playerId, $this->password);

        app()->repository->save($this->draft);

        return $secret;
    }
}