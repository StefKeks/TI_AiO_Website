<?php

declare(strict_types=1);

namespace App\Push;

use App\Draft\Draft;
use App\Draft\PlayerId;
use App\Game\Game;
use App\Game\GamePhase;

/**
 * Tells players that it's their turn, even if they've closed the website.
 */
final class TurnNotifier
{
    public function __construct(
        private readonly Draft $draft,
        private readonly PushRepository $repository = new PushRepository(),
        private readonly PushSender $sender = new PushSender(),
    ) {
    }

    /** @param ?string $before id of the player whose turn it was before something changed */
    public function draftChanged(?string $before): void
    {
        $current = $this->draft->currentPlayerId;
        if ($current == null || $current->value === $before) {
            return;
        }

        $player = $this->draft->playerById($current);
        $open = array_keys(array_filter([
            'a faction' => $player->pickedFaction == null,
            'a slice' => $player->pickedSlice === null,
            'a position' => $player->pickedPosition === null,
        ]));
        // partners in an alliance might have to pick the same thing
        $text = $this->draft->settings->allianceMode ? 'make your pick' : 'pick ' . implode(' or ', $open);
        $this->tell($current, $text, 'd/' . $this->draft->id);
    }

    /** @param ?string $before id of the player whose turn it was before something changed */
    public function gameChanged(Game $game, ?string $before): void
    {
        $state = $game->state();
        $current = $state->thinking();
        if ($current == null || $current === $before) {
            return;
        }

        $this->tell(
            PlayerId::fromString($current),
            $state->phase == GamePhase::STRATEGY ? 'choose a strategy card' : 'round ' . $state->round,
            'd/' . $this->draft->id . '/game',
        );
    }

    private function tell(PlayerId $player, string $text, string $page): void
    {
        $devices = $this->repository->devicesOf($this->draft->id, $player, $this->draft->secrets);
        $gone = $this->sender->send($devices, [
            'title' => 'It\'s your turn!',
            'body' => html_entity_decode((string) $this->draft->settings->name) . ': ' . $text,
            'url' => url($page),
            'tag' => 'turn-' . $this->draft->id,
        ]);
        foreach ($gone as $device) {
            $this->repository->remove($this->draft->id, $device->endpoint);
        }
    }
}