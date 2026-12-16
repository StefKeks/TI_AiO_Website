<?php

declare(strict_types=1);

namespace App\Game;

/** The exception code doubles as the http status code */
class GameException extends \Exception
{
    public static function notFound(): self
    {
        return new self(t('This game has not been started yet'), 404);
    }

    public static function notAllowed(): self
    {
        return new self(t('Only players at this table can do this. Claim your name on the draft page first.'), 403);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 400);
    }

    /** Someone else has changed the game in the meantime */
    public static function outdated(): self
    {
        return new self(t('Someone else was faster. The page now shows the current state of the game.'), 409);
    }
}