<?php

declare(strict_types=1);

namespace App\Game;

use App\TwilightImperium\Faction;

/** What the page of the game tracker needs to know */
class GameView
{
    private readonly GameState $state;

    public function __construct(
        private readonly Game $game,
        private readonly int $now,
    ) {
        $this->state = $this->game->state();
    }

    public function toArray(): array
    {
        $state = $this->state;
        $state->advanceClock($this->now);

        return [
            'started' => true,
            'started_at' => $this->game->startedAt,
            'revision' => $this->game->revision(),
            'version' => $this->game->version(),
            'options' => $this->game->options->toArray(),
            'round' => $state->round,
            'phase' => $state->phase->value,
            'turn' => $state->turn,
            'speaker' => $state->speaker,
            'thinking' => $state->thinking(),
            'cards_per_player' => $state->cardsPerPlayer(),
            'cards' => $this->cards(),
            'zero_token' => $state->naalu() != null ? $state->zeroToken : null,
            'players' => array_map($this->player(...), $state->order()),
            'objectives' => array_map(fn (string $id) => [
                ...Objective::find($id)->toArray(),
                'scored' => $state->scored[$id] ?? [],
            ], $state->revealed),
            'needs_objective' => $state->needsNewObjective(),
            'agenda_is_next' => $state->agendaIsNext(),
            'tokens' => array_map(
                fn (string $id, string $name) => ['id' => $id, 'name' => $name, 'player' => $state->tokens[$id] ?? null],
                array_keys($state->availableTokens()),
                array_values($state->availableTokens()),
            ),
            'supports' => (object) $state->supports,
            'groups' => array_values($state->groups()),
            'verdict' => $state->phase == GamePhase::FINISHED ? null : $state->verdict(),
            'winners' => $state->winners,
            'clock' => [
                'paused' => $state->paused || $state->phase == GamePhase::FINISHED,
                'turn' => $state->turnSeconds,
                'total' => $state->tableSeconds + array_sum($state->seconds),
            ],
            'log' => $state->log,
        ];
    }

    private function cards(): array
    {
        return array_map(fn (int $number, string $name) => [
            'number' => $number,
            'name' => t($name),
            'player' => $this->state->cards[$number] ?? null,
            'played' => in_array($number, $this->state->playedCards),
            'trade_goods' => $this->state->tradeGoods[$number],
        ], array_keys(GameState::CARDS), GameState::CARDS);
    }

    private function player(string $id): array
    {
        $player = $this->game->players[$id];

        return [
            ...$player->toArray(),
            'faction_id' => Faction::all()[$player->faction]->id ?? null,
            'points' => $this->state->points($id),
            'points_from' => $this->state->pointsFrom($id),
            'secrets' => count($this->state->secretsOf($id)),
            'cards' => $this->state->cardsOf($id),
            'passed' => in_array($id, $this->state->passed),
            'eliminated' => in_array($id, $this->state->eliminated),
            'seconds' => $this->state->seconds[$id],
        ];
    }

    /** Short version for the overview of all tables */
    public function summary(): array
    {
        $state = $this->state;
        $players = array_map(fn (string $id) => [
            'name' => $this->game->players[$id]->name,
            'faction' => $this->game->players[$id]->faction,
            'faction_id' => Faction::all()[$this->game->players[$id]->faction]->id ?? null,
            'points' => $state->points($id),
            'current' => $state->thinking() === $id,
            'winner' => in_array($id, $state->winners),
        ], $state->order());
        usort($players, fn (array $a, array $b) => [$b['winner'], $b['points']] <=> [$a['winner'], $a['points']]);

        return [
            'state' => $state->phase == GamePhase::FINISHED ? 'finished' : 'playing',
            'round' => $state->round,
            'phase' => $state->phase->value,
            'steps' => $this->game->options->target,
            'steps_done' => min($this->game->options->target, max(array_column($players, 'points'))),
            'players' => $players,
        ];
    }
}