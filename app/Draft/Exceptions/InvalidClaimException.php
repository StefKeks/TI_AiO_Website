<?php

declare(strict_types=1);

namespace App\Draft\Exceptions;

class InvalidClaimException extends \Exception
{
    public static function wrongPassword(): self
    {
        return new self('Wrong password', 403);
    }

    public static function playerAlreadyClaimed() {
        return new self('Cannot claim player: Player is already claimed');
    }

    public static function playerNotClaimed() {
        return new self('Cannot unclaim player: Player not claimed');
    }
}