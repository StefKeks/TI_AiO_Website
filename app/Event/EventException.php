<?php

declare(strict_types=1);

namespace App\Event;

/** The exception code doubles as the http status code */
class EventException extends \Exception
{
    public static function notFound(): self
    {
        return new self(t('Event not found'), 404);
    }

    public static function notAllowed(): self
    {
        return new self(t('You are not allowed to do this.'), 403);
    }

    public static function invalid(string $message): self
    {
        return new self($message, 400);
    }
}
