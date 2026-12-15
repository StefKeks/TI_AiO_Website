<?php

declare(strict_types=1);

namespace App\Event;

enum TieBreak: string
{
    /** Backup votes decide, every table gets the same bans */
    case BACKUP = 'backup';
    /** The tied factions are divided over the tables */
    case SPLIT = 'split';
    /** Backup votes decide, factions that are still tied after that are divided over the tables */
    case BOTH = 'both';
}
