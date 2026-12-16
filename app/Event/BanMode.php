<?php

declare(strict_types=1);

namespace App\Event;

enum BanMode: string
{
    /** Everyone votes in secret, the factions with the most votes are banned */
    case VOTE = 'vote';
    /** The same, but your first choice is worth more than your last */
    case WEIGHTED = 'weighted';
    /** Everyone gets their own ban(s), one player after the other */
    case TURNS = 'turns';
    /** Everyone gets their own ban(s), all at the same time and without seeing the others */
    case SECRET = 'secret';

    /** Whether the group decides together, instead of everyone having their own bans */
    public function isVote(): bool
    {
        return $this == self::VOTE || $this == self::WEIGHTED;
    }
}