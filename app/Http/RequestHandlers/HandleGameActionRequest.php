<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Draft;
use App\Game\Game;
use App\Http\HttpResponse;
use App\Push\TurnNotifier;

class HandleGameActionRequest extends GameRequestHandler
{
    private const TEXT_PARAMETERS = ['type', 'player', 'from', 'objective', 'token', 'note', 'phase'];
    private const NUMBER_PARAMETERS = ['card', 'amount', 'points', 'turn', 'round'];

    protected function handleDraft(Draft $draft): HttpResponse
    {
        $name = $this->nameOfParticipant($draft);

        $before = null;
        $game = app()->games()->update($draft->id, function (Game $game) use ($name, &$before): void {
            $before = $game->state()->thinking();
            if ($this->stringParameter('type') == 'undo') {
                $game->undo((int) $this->stringParameter('revision'));
            } else {
                $game->act($this->action(), $name, time(), $this->stringParameter('confirmed') == '1');
            }
        });
        app()->afterResponse(fn () => (new TurnNotifier($draft))->gameChanged($game, $before));

        return $this->gameJson($game);
    }

    private function action(): array
    {
        $action = [];
        foreach (self::TEXT_PARAMETERS as $key) {
            if ($this->stringParameter($key) !== '') {
                $action[$key] = mb_substr($this->stringParameter($key), 0, 200);
            }
        }
        foreach (self::NUMBER_PARAMETERS as $key) {
            if ($this->stringParameter($key) !== '') {
                $action[$key] = (int) $this->stringParameter($key);
            }
        }

        $winners = $this->request->get('winners', []);
        if (is_array($winners) && ! empty($winners)) {
            $action['winners'] = array_slice(array_values(array_filter($winners, 'is_string')), 0, 8);
        }

        return $action;
    }
}