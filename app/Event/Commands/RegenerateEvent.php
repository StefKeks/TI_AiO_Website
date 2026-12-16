<?php

declare(strict_types=1);

namespace App\Event\Commands;

use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Commands\GenerateSlicePool;
use App\Draft\Draft;
use App\Draft\Seed;
use App\Event\Event;
use App\Event\EventException;
use App\Event\EventTable;
use App\Shared\Command;

/**
 * Gives all tables the same new slices and/or factions. Tables that are still voting get them once they open.
 */
class RegenerateEvent implements Command
{
    public function __construct(
        private readonly string $eventId,
        private readonly bool $regenerateSlices,
        private readonly bool $regenerateFactions,
    ) {
    }

    public function handle(): void
    {
        app()->events()->update($this->eventId, function (Event $event): void {
            $open = array_filter($event->tables, fn (EventTable $t) => $t->isOpen());
            $drafts = array_map(fn (EventTable $t) => app()->repository->load($t->draftId), $open);

            if (array_any($drafts, fn (Draft $d) => ! $d->canRegenerate())) {
                throw EventException::invalid("Can't regenerate: one of the tables has already started drafting");
            }

            if ($this->regenerateFactions && $event->factionPool !== null && count($open) < count($event->tables)) {
                throw EventException::invalid("Can't draw new factions: another table is still voting on these");
            }

            $seed = new Seed();
            if ($this->regenerateSlices) {
                $event->slices = (new GenerateSlicePool($event->settings->withNewSeed($seed)))->handle();
            }
            if ($this->regenerateFactions) {
                $event->factionSeed = $seed;
            }

            foreach ($drafts as $draft) {
                if ($this->regenerateSlices) {
                    $draft->slicePool = $event->slices;
                }
                if ($this->regenerateFactions) {
                    $draft->factionPool = (new GenerateFactionPool(
                        $draft->settings->withNewSeed($seed),
                        $draft->bannedFactions,
                    ))->handle();
                }
                app()->repository->save($draft);
            }
        });
    }
}
