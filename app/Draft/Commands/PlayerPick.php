<?php

declare(strict_types=1);

namespace App\Draft\Commands;

use App\Draft\AllianceRules;
use App\Draft\Draft;
use App\Draft\Exceptions\InvalidPickException;
use App\Draft\Pick;
use App\Draft\PickCategory;
use App\Shared\Command;
use App\TwilightImperium\Faction;

class PlayerPick implements Command
{
    public function __construct(
        public Draft $draft,
        public Pick $pick,
    ) {
    }

    public function handle(): Draft
    {
        $player = $this->draft->playerById($this->pick->playerId);

        if ($player->id->value !== $this->draft->currentPlayerId?->value) {
            throw InvalidPickException::notPlayersTurn();
        }
        if (! in_array($this->pick->pickedOption, $this->options(), true)) {
            throw InvalidPickException::notAnOption($this->pick->pickedOption);
        }

        foreach($this->draft->players as $p) {
            if ($p->getPick($this->pick->category) == $this->pick->pickedOption) {
                throw InvalidPickException::optionAlreadyPicked($this->pick->pickedOption);
            }
        }

        if ($this->pick->category == PickCategory::FACTION && in_array($this->pick->pickedOption, $this->draft->blockedFactions(), true)) {
            throw InvalidPickException::homeOfKeleresIsNeeded();
        }

        $updatedPlayer = $player->pick($this->pick);
        $this->checkAllianceRules();

        $this->draft->updatePlayerData($updatedPlayer);

        $this->draft->log[] = $this->pick;
        $this->draft->updateCurrentPlayer();

        app()->repository->save($this->draft);

        return $this->draft;
    }

    private function checkAllianceRules(): void
    {
        if (! $this->draft->settings->allianceMode) {
            return;
        }

        $rules = new AllianceRules($this->draft);
        if (! in_array($this->pick->category, $rules->categories(), true)) {
            throw InvalidPickException::partnerPickedSomethingElse();
        }
        if ($this->pick->category == PickCategory::POSITION && ! in_array($this->pick->pickedOption, $rules->positions(), true)) {
            throw InvalidPickException::teamsNeedThisPosition();
        }
    }

    /** @return array<string> */
    private function options(): array
    {
        return match ($this->pick->category) {
            PickCategory::FACTION => array_map(fn (Faction $f) => $f->name, $this->draft->factionPool),
            PickCategory::SLICE => array_map(strval(...), array_keys($this->draft->slicePool)),
            PickCategory::POSITION => array_map(strval(...), array_keys(array_values($this->draft->players))),
        };
    }
}