<?php

declare(strict_types=1);

namespace App\TwilightImperium;

use Random\Engine\Mt19937;
use Random\Randomizer;

class GalacticEvent
{
    /** @var array<string, GalacticEvent> */
    private static array $allEvents;

    public function __construct(
        public readonly string $id,
        public readonly string $name,
        /** From 1 to 3 */
        public readonly int $complexity,
        /** What it's about, in one or two short sentences */
        public readonly string $summary,
        /** @var array<string, string> $effect what it does, by when it happens or what it changes */
        public readonly array $effect,
        /** Something to keep in mind while drafting */
        public readonly ?string $draftNote = null,
    ) {
    }

    /** @return array<string, GalacticEvent> */
    public static function all(): array
    {
        if (! isset(self::$allEvents)) {
            self::$allEvents = array_map(
                fn (array $e) => new self($e['id'], $e['name'], $e['complexity'], $e['summary'], $e['effect'], $e['draft_note'] ?? null),
                json_decode(file_get_contents('data/galactic-events.json'), true),
            );
        }

        return self::$allEvents;
    }

    /**
     * Draw random events. Doesn't touch the global random generator.
     *
     * @param array<string> $accepted ids of the events that can be drawn
     * @return array<string> event ids
     */
    public static function draw(array $accepted, int $number, int $seed): array
    {
        $shuffled = (new Randomizer(new Mt19937($seed)))->shuffleArray(array_values($accepted));

        return array_slice($shuffled, 0, max(0, $number));
    }
}
