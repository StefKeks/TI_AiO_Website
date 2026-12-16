<?php

declare(strict_types=1);

namespace App\Draft\Exceptions;

use App\Draft\PickCategory;

class InvalidPickException extends \Exception
{
    public static function playerHasAlreadyPicked(PickCategory $category)
    {
        return new self('Player has already picked ' . $category->value);
    }

    public static function optionAlreadyPicked($value)
    {
        return new self('Other player has already picked ' . $value);
    }

    public static function notAnOption(string $value): self
    {
        return new self($value . ' is not one of the options');
    }

    public static function homeOfKeleresIsNeeded(): self
    {
        return new self('The Council Keleres need the home system of the Mentak, the Xxcha or the Argent Flight, so one of them has to stay free');
    }

    public static function partnerPickedSomethingElse(): self
    {
        return new self('You have to pick from the same category as your partner');
    }

    public static function teamsNeedThisPosition(): self
    {
        return new self('With this position, some partners couldn\'t sit together anymore');
    }

    public static function cannotUnpick(PickCategory $category)
    {
        return new self('Cannot undo pick: Player has not picked ' . $category->value);
    }

    public static function notPlayersTurn()
    {
        return new self("It's not your turn!");
    }
}