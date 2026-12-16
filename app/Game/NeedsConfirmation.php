<?php

declare(strict_types=1);

namespace App\Game;

/**
 * Something that usually isn't allowed, or is probably a mistake.
 * There are cards that break almost every rule, so players can do it anyway.
 */
class NeedsConfirmation extends GameException
{
    public function __construct(string $question)
    {
        parent::__construct($question, 409);
    }
}