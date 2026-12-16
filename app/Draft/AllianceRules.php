<?php

declare(strict_types=1);

namespace App\Draft;

use App\TwilightImperium\AllianceTeamPosition;

/**
 * What the current player can pick from in alliance mode, depending on what their partner and the others have picked.
 */
class AllianceRules
{
    private readonly Player $player;

    public function __construct(
        private readonly Draft $draft,
    ) {
        $this->player = $draft->playerById($draft->currentPlayerId);
    }

    /** @return array<PickCategory> */
    public function categories(): array
    {
        $open = array_filter(PickCategory::cases(), fn (PickCategory $c) => $this->player->getPick($c) === null);
        if (! $this->draft->settings->allianceForceDoublePicks) {
            return array_values($open);
        }

        $partners = array_filter($this->draft->players, fn (Player $p) => $p !== $this->player && $p->team === $this->player->team);
        $pickedByPartner = array_filter(
            $open,
            fn (PickCategory $c) => array_any($partners, fn (Player $p) => $p->getPick($c) !== null),
        );

        return array_values($pickedByPartner ?: $open);
    }

    /** @return array<string> */
    public function positions(): array
    {
        $teams = [];
        foreach ($this->draft->players as $player) {
            if ($player->pickedPosition !== null) {
                $teams[(int) $player->pickedPosition] = (string) $player->team;
            }
        }

        $free = array_values(array_diff(range(0, count($this->draft->players) - 1), array_keys($teams)));
        $allowed = array_filter($free, fn (int $seat) => $this->everyTeamFits([$seat => (string) $this->player->team] + $teams));

        // drafts from before this rule might not work out anymore, but they can still be finished
        return array_map(strval(...), array_values($allowed ?: $free));
    }

    /**
     * There's only one way to split the seats into pairs that are opposite each other, and two ways to split them
     * into neighbors: 1-2, 3-4, 5-6 or 2-3, 4-5, 6-1. In one of them, every team needs a pair for itself.
     *
     * @param array<int, string> $teams by seat
     */
    private function everyTeamFits(array $teams): bool
    {
        $seats = count($this->draft->players);
        $waysToPair = match ($this->draft->settings->allianceTeamPosition) {
            AllianceTeamPosition::OPPOSITES => [fn (int $seat) => ($seat + intdiv($seats, 2)) % $seats],
            AllianceTeamPosition::NEIGHBORS => [
                fn (int $seat) => $seat % 2 == 0 ? $seat + 1 : $seat - 1,
                fn (int $seat) => ($seat % 2 == 0 ? $seat - 1 + $seats : $seat + 1) % $seats,
            ],
            default => null,
        };
        if ($waysToPair === null) {
            return true;
        }

        return array_any($waysToPair, fn (callable $partnerOf) => array_all(
            $teams,
            fn (string $team, int $seat) => array_all(
                $teams,
                // partners have to sit in the same pair of seats, everyone else in another one
                fn (string $other, int $otherSeat) => $otherSeat == $seat || ($team == $other) == ($otherSeat == $partnerOf($seat)),
            ),
        ));
    }
}