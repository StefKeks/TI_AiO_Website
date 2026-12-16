<?php

declare(strict_types=1);

namespace App\Game;

enum GamePhase: string
{
    case STRATEGY = 'strategy';
    case ACTION = 'action';
    case STATUS = 'status';
    case AGENDA = 'agenda';
    case FINISHED = 'finished';
}