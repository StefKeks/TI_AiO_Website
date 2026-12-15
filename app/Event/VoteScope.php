<?php

declare(strict_types=1);

namespace App\Event;

enum VoteScope: string
{
    /** Everyone votes together, the result applies to all tables */
    case SHARED = 'shared';
    /** Every table holds its own vote */
    case TABLE = 'table';
}
