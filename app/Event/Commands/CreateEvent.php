<?php

declare(strict_types=1);

namespace App\Event\Commands;

use App\Draft\Commands\GenerateFactionPool;
use App\Draft\Commands\GenerateSlicePool;
use App\Draft\DraftId;
use App\Draft\Passwords;
use App\Draft\PlayerId;
use App\Draft\Settings;
use App\Event\BanSettings;
use App\Event\Event;
use App\Event\EventException;
use App\Event\EventPlayer;
use App\Event\EventTable;
use App\Shared\Command;
use App\TwilightImperium\AllianceTeamMode;
use Random\Randomizer;

class CreateEvent implements Command
{
    public const MAX_TABLES = 20;
    public const MAX_PLAYERS_PER_TABLE = 8;

    public function __construct(
        /** Contains the names of all players, the other settings apply to each table */
        private readonly Settings $settings,
        private readonly int $numberOfTables,
        private readonly BanSettings $bans,
        private readonly bool $seatInOrder = false,
        private readonly Passwords $passwords = new Passwords(),
        /** @var array<string> $proposedGalacticEvents players vote on these, so this needs a ban vote */
        private readonly array $proposedGalacticEvents = [],
    ) {
    }

    public function handle(): Event
    {
        $this->validate();

        $players = [];
        $tables = [];
        foreach ($this->seatPlayers() as $i => $names) {
            $tables[] = new EventTable($i + 1);
            foreach ($names as $name) {
                $player = new EventPlayer(PlayerId::generate(), $name, $i + 1);
                $players[$player->id->value] = $player;
            }
        }

        $event = new Event(
            DraftId::generate(),
            $this->passwords->createSecrets(array_map(fn (EventPlayer $p) => $p->name, $players)),
            $this->settings,
            $this->bans,
            $players,
            $tables,
            // generated right away, so impossible settings don't come to light after everyone has voted
            (new GenerateSlicePool($this->settings))->handle(),
            $this->settings->seed,
            $this->proposedGalacticEvents,
        );

        if (! $this->bans->enabled()) {
            (new OpenTables($event))->handle();
        }

        app()->events()->create($event);

        return $event;
    }

    private function playersPerTable(): int
    {
        return intdiv(count($this->settings->playerNames), $this->numberOfTables);
    }

    private function validate(): void
    {
        if ($this->numberOfTables < 1 || $this->numberOfTables > self::MAX_TABLES) {
            throw EventException::invalid(sprintf('Number of tables should be between 1 and %d', self::MAX_TABLES));
        }
        if ($this->bans->count < 0) {
            throw EventException::invalid("Number of bans can't be negative");
        }

        $names = $this->settings->playerNames;
        if (count($names) % $this->numberOfTables != 0) {
            throw EventException::invalid(
                sprintf("%d players can't be divided evenly over %d tables", count($names), $this->numberOfTables),
            );
        }
        if ($this->playersPerTable() > self::MAX_PLAYERS_PER_TABLE) {
            throw EventException::invalid(sprintf('Maximum %d players per table', self::MAX_PLAYERS_PER_TABLE));
        }
        if ($this->settings->allianceMode && $this->playersPerTable() % 2 != 0) {
            throw EventException::invalid('Alliance mode needs an even number of players at each table');
        }

        // names have to be filled in and unique across all tables, the rest is validated per table
        $this->settings->validatePlayerNames();
        $this->settings
            ->forTable(array_slice($names, 0, $this->playersPerTable()), $this->settings->name)
            ->validate();

        $available = count((new GenerateFactionPool($this->settings))->candidates());
        $needed = $this->settings->numberOfFactions + $this->bans->count;
        if ($this->bans->enabled() && $available < $needed) {
            throw EventException::invalid(sprintf(
                'Not enough factions: drafting %d and banning %d takes %d factions, but only %d are available',
                $this->settings->numberOfFactions,
                $this->bans->count,
                $needed,
                $available,
            ));
        }
    }

    /** @return array<array<string>> player names for each table */
    private function seatPlayers(): array
    {
        $entered = $this->settings->playerNames;
        $names = $entered;

        if (! $this->seatInOrder) {
            // preset teams are entered in pairs, these should end up at the same table
            $hasPresetTeams = $this->settings->allianceTeamMode == AllianceTeamMode::PRESET;
            $groups = (new Randomizer())->shuffleArray(array_chunk($names, $hasPresetTeams ? 2 : 1));
            $names = array_merge(...$groups);
        }

        // within a table, stick to the order in which names were entered
        return array_map(
            fn (array $table) => array_values(
                array_filter($entered, fn (string $name) => in_array($name, $table, true)),
            ),
            array_chunk($names, $this->playersPerTable()),
        );
    }
}
