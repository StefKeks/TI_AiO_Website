<?php

declare(strict_types=1);

namespace App\Http\RequestHandlers;

use App\Draft\Commands\GenerateDraft;
use App\Draft\Exceptions\InvalidDraftSettingsException;
use App\Draft\Name;
use App\Draft\Seed;
use App\Draft\Settings;
use App\Event\BanMode;
use App\Event\BanSettings;
use App\Event\Commands\CreateEvent;
use App\Event\EventException;
use App\Event\TieBreak;
use App\Event\VoteScope;
use App\Http\HttpRequest;
use App\Http\HttpResponse;
use App\Http\RequestHandler;
use App\TwilightImperium\AllianceTeamMode;
use App\TwilightImperium\AllianceTeamPosition;
use App\TwilightImperium\Edition;
use App\TwilightImperium\GalacticEvent;

class HandleGenerateDraftRequest extends RequestHandler
{
    private const NO_ADMINS = 'Choose at least one admin for each table';

    /** 20 tables with 8 players */
    private const MAX_PLAYERS = 160;
    private const MAX_NAME_LENGTH = 60;

    private Settings $settings;

    public function __construct(HttpRequest $request)
    {
        parent::__construct($request);
        // parse settings from request
        $this->settings = $this->settingsFromRequest();
    }

    public function handle(): HttpResponse
    {
        if ($this->numberOfBans() == 0) {
            // there's no vote, so drawn events are used right away
            $this->settings->galacticEvents = [...$this->settings->galacticEvents, ...$this->drawGalacticEvents()];
        }

        if ($this->numberOfTables() != 1 || $this->numberOfBans() != 0) {
            return $this->handleEvent();
        }

        try {
            $this->settings->validate();
        } catch (InvalidDraftSettingsException $e) {
            return $this->error($e->getMessage(), 400);
        }

        $tableAdmins = $this->tableAdmins();
        if ($tableAdmins === []) {
            return $this->error(self::NO_ADMINS, 400);
        }

        try {
            $draft = dispatch(new GenerateDraft($this->settings, $this->adminPassword()));
        } catch (InvalidDraftSettingsException $e) {
            // there might be no slices with these settings
            return $this->error($e->getMessage(), 400);
        }
        foreach ($tableAdmins === null ? [] : $draft->players as $player) {
            if (in_array($player->name, $tableAdmins, true)) {
                $draft->secrets->setTableAdmin($player->id, true);
            }
        }

        app()->repository->save($draft);

        return $this->json([
            'id' => $draft->id,
            'admin' => $draft->secrets->adminSecret,
        ]);
    }

    private function numberOfTables(): int
    {
        return (int) $this->request->get('num_tables', 1);
    }

    private function numberOfBans(): int
    {
        if ($this->textParameter('ban_mode') == 'none') {
            return 0;
        }

        // more than there are factions is impossible anyway
        return min((int) $this->request->get('num_bans', 0), 1000);
    }

    /** @return ?array<string> names of players, null if the organiser is the only admin */
    private function tableAdmins(): ?array
    {
        if ($this->request->get('choose_admins') != 'on') {
            return null;
        }

        // these are the positions in the list of players
        return array_values(array_intersect_key(
            $this->settings->playerNames,
            array_flip(array_filter((array) $this->request->get('table_admins', []), is_numeric(...))),
        ));
    }

    /** Multiple tables and/or a ban vote */
    private function handleEvent(): HttpResponse
    {
        $tableAdmins = $this->tableAdmins();
        if ($tableAdmins === []) {
            return $this->error(self::NO_ADMINS, 400);
        }

        try {
            $event = dispatch(new CreateEvent(
                $this->settings,
                $this->numberOfTables(),
                new BanSettings(
                    $this->numberOfBans(),
                    VoteScope::tryFrom($this->textParameter('vote_scope')) ?? VoteScope::SHARED,
                    TieBreak::tryFrom($this->textParameter('tie_break')) ?? TieBreak::BACKUP,
                    BanMode::tryFrom($this->textParameter('ban_mode')) ?? BanMode::VOTE,
                ),
                $this->request->get('seat_in_order') == 'on',
                $this->adminPassword(),
                $this->numberOfBans() == 0 ? [] : $this->drawGalacticEvents(),
                $tableAdmins ?? [],
                $this->request->get('arrange_tables') == 'on',
            ));
        } catch (InvalidDraftSettingsException $e) {
            return $this->error($e->getMessage(), 400);
        } catch (EventException $e) {
            return $this->error($e->getMessage(), $e->getCode());
        }

        return $this->json([
            'event' => $event->id,
            'admin' => $event->secrets->adminSecret,
        ]);
    }

    /** @return array<string> */
    private function galacticEventsMarkedAs(string $choice): array
    {
        $marked = array_keys((array) $this->request->get('galactic_events', []), $choice, true);

        return array_values(array_intersect(array_keys(GalacticEvent::all()), $marked));
    }

    /** @return array<string> */
    private function drawGalacticEvents(): array
    {
        return GalacticEvent::draw(
            $this->galacticEventsMarkedAs('accepted'),
            (int) $this->request->get('num_random_events', 1),
            $this->settings->seed->getValue(),
        );
    }

    private function adminPassword(): string
    {
        return trim($this->textParameter('admin_password'));
    }

    private function textParameter(string $key): string
    {
        $value = $this->request->get($key, '');

        return is_string($value) ? $value : '';
    }

    private function settingsFromRequest(): Settings
    {
        $playerNames = [];
        for ($i = 0; $i < min((int) $this->request->get('num_players'), self::MAX_PLAYERS); $i++) {
            $playerNames[] = mb_substr(trim($this->request->get('player')[$i] ?? ''), 0, self::MAX_NAME_LENGTH);
        }

        $allianceMode = (bool) $this->request->get('alliance_on', false);

        $customSlices = [];
        if ($this->request->get('custom_slices', '') != '') {
            $sliceData = explode("\n", $this->request->get('custom_slices'));
            foreach ($sliceData as $s) {
                $slice = [];
                $t = explode(',', $s);
                foreach ($t as $tile) {
                    $tile = ltrim(trim($tile), '0');
                    $slice[] = $tile;
                }
                $customSlices[] = $slice;
            }
        }

        return new Settings(
            $playerNames,
            $this->request->get('preset_draft_order') == 'on',
            new Name($this->request->get('game_name')),
            new Seed($this->request->get('seed') != null ? (int) $this->request->get('seed') : null),
            (int) $this->request->get('num_slices'),
            (int) $this->request->get('num_factions'),
            $this->tileSetsFromRequest(),
            $this->factionSetsFromRequest(),
            $this->request->get('include_keleres') == 'on',
            $this->request->get('wormholes') == 'on',
            $this->request->get('max_wormhole') == 'on',
            (int) $this->request->get('min_legendaries'),
            (float) $this->request->get('min_inf'),
            (float) $this->request->get('min_res'),
            (float) $this->request->get('min_total'),
            (float) $this->request->get('max_total'),
            (array) $this->request->get('custom_factions', []),
            $customSlices,
            $allianceMode,
            $allianceMode ? AllianceTeamMode::from($this->request->get('alliance_teams')) : null,
            $allianceMode ? AllianceTeamPosition::from($this->request->get('alliance_teams_position')) : null,
            $allianceMode ? in_array($this->request->get('force_double_picks'), ['on', 'true'], true) : null,
            $this->galacticEventsMarkedAs('forced'),
            $this->request->get('show_timer') == 'on',
        );
    }

    protected function tileSetsFromRequest()
    {
        $sets = [Edition::BASE_GAME];
        foreach((array) $this->request->get('tileSets', []) as $key => $value) {
            $edition = Edition::from($key);
            if ($value == 'on' && ! in_array($edition, $sets) && ! $edition->isArchived()) {
                $sets[] = $edition;
            }
        }

        return $sets;
    }

    protected function factionSetsFromRequest()
    {
        $sets = [];
        foreach((array) $this->request->get('factionSets', []) as $key => $value) {
            $edition = Edition::from($key);
            if ($value == 'on' && ! $edition->isArchived()) {
                $sets[] = $edition;
            }
        }

        return $sets;
    }

    /** used for tests */
    public function settingValue($field) {
        return $this->settings->$field;
    }
}