<?php

declare(strict_types=1);

namespace App\Event;

use App\Draft\Draft;
use App\Draft\Exceptions\DraftRepositoryException;
use App\Draft\Player;
use App\Game\GameView;
use App\TwilightImperium\Faction;

/**
 * Progress of all tables, for the organiser or a big screen
 */
class EventOverview
{
    public function __construct(
        private readonly Event $event,
    ) {
    }

    public function toArray(): array
    {
        return ['tables' => array_map(fn (EventTable $t) => $this->table($t), $this->event->tables)];
    }

    private function table(EventTable $table): array
    {
        $data = [
            'number' => $table->number,
            'draft' => $table->draftId,
            'banned' => $table->banResult->banned ?? [],
        ];

        if (! $table->isOpen()) {
            $players = $this->event->playersAt($table);
            $current = $this->event->currentBanners();

            return [
                ...$data,
                'state' => match (true) {
                    $this->event->isSeating() => $table->locked ? 'locked' : 'seating',
                    $this->event->bans->mode->isVote() => 'voting',
                    default => 'banning',
                },
                'steps' => count($players),
                'steps_done' => count(array_filter($players, fn (EventPlayer $p) => $p->voted)),
                'players' => array_map(fn (EventPlayer $p) => [
                    'name' => $p->name,
                    'voted' => $p->voted,
                    'bans' => $p->bans,
                    'current' => in_array($p->id->value, $current, true),
                ], $players),
            ];
        }

        try {
            $draft = app()->repository->load($table->draftId);
        } catch (DraftRepositoryException) {
            return [...$data, 'draft' => null, 'state' => 'deleted', 'steps' => 1, 'steps_done' => 1, 'players' => []];
        }

        if (app()->games()->exists($table->draftId)) {
            return [...$data, ...(new GameView(app()->games()->load($table->draftId), time()))->summary()];
        }

        return [
            ...$data,
            'state' => $draft->isDone ? 'done' : 'drafting',
            'steps' => count($draft->players) * 3,
            'steps_done' => count($draft->log),
            'turn_seconds' => $draft->settings->showTimer && $draft->turnStartedAt != null
                ? max(0, time() - $draft->turnStartedAt)
                : null,
            'players' => $this->players($draft),
        ];
    }

    private function players(Draft $draft): array
    {
        $players = array_values($draft->players);
        if ($draft->isDone) {
            // the order around the table, starting with the speaker
            usort($players, fn (Player $a, Player $b) => (int) $a->pickedPosition <=> (int) $b->pickedPosition);
        }

        $factions = Faction::all();

        return array_map(fn (Player $p) => [
            'name' => $p->name,
            'current' => ! $draft->isDone && $draft->currentPlayerId?->value === $p->id->value,
            'faction' => $p->pickedFaction,
            'faction_id' => $p->pickedFaction != null ? $factions[$p->pickedFaction]->id : null,
            'slice' => $p->pickedSlice != null ? (int) $p->pickedSlice + 1 : null,
            'position' => match ($p->pickedPosition) {
                null => null,
                '0' => 'Speaker',
                default => ordinal((int) $p->pickedPosition + 1),
            },
        ], $players);
    }
}
