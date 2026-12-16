<?php

declare(strict_types=1);

namespace App\Game;

/**
 * The rules of the game tracker. Starts at the beginning of the game and gets all actions one by one.
 *
 * Impossible things throw a GameException, unusual things a NeedsConfirmation (unless they've been confirmed).
 */
class GameState
{
    public const CARDS = [
        1 => 'Leadership',
        2 => 'Diplomacy',
        3 => 'Politics',
        4 => 'Construction',
        5 => 'Trade',
        6 => 'Warfare',
        7 => 'Technology',
        8 => 'Imperial',
    ];
    private const IMPERIAL = 8;
    private const NAALU = 'The Naalu Collective';
    private const ARGENT = 'The Argent Flight';

    /** Public objectives of each stage that are put on the table during setup */
    private const OBJECTIVES_PER_STAGE = 5;
    private const MAX_SECRETS = 3;

    /** Cards worth 1 point to whoever has them */
    private const TOKENS = [
        'custodians' => 'Custodians token',
        'styx' => 'Styx',
        'shard' => 'Shard of the Throne',
    ];

    private const CHANGES_POINTS = ['score', 'unscore', 'token', 'support', 'points', 'remove_points', 'eliminate'];

    public int $round = 1;
    public GamePhase $phase = GamePhase::STRATEGY;
    public string $speaker;

    /** @var array<int, string> player ids by number of the strategy card */
    public array $cards = [];
    /** @var array<int> */
    public array $playedCards = [];
    /** @var array<int, int> by number of the strategy card */
    public array $tradeGoods;
    /** Player who goes first because of the Naalu "0" token */
    public ?string $zeroToken;

    /** Whose turn it is in the action phase */
    public ?string $current = null;
    /** Goes up with every turn, to recognise someone tapping a button twice */
    public int $turn = 0;
    /** @var array<string> in the order they passed */
    public array $passed = [];
    /** @var array<string> */
    public array $eliminated = [];

    /** @var array<string> ids of public objectives */
    public array $revealed = [];
    /** @var array<string> public objectives that aren't part of the original ten */
    private array $extra = [];
    /** @var array<string, array<string>> player ids by objective */
    public array $scored = [];
    /** @var array<string, string> player ids by token */
    public array $tokens = [];
    /** @var array<string, string> who has a Support for the Throne, by its original owner */
    public array $supports = [];
    /** @var array<int, array{player: string, amount: int, note: string}> */
    public array $otherPoints = [];

    private bool $imperialScored = false;
    /** @var array<string> during this status phase */
    private array $revealedNow = [];
    /** @var array<string, int> public objectives scored in this status phase */
    private array $statusPublic = [];
    /** @var array<string, int> */
    private array $statusSecret = [];
    /** @var array<string, int> points at the start of this status phase */
    private array $statusPoints = [];

    /** @var array<string> players or teams that have enough points to win, in the order they got there */
    private array $reached = [];
    /** @var array<string> */
    public array $winners = [];

    /** @var array<string, int> how long each player has been thinking */
    public array $seconds;
    /** Everything that isn't the turn of a single player */
    public int $tableSeconds = 0;
    public int $turnSeconds = 0;
    /** The clock starts with the first strategy card, so there's time for setup */
    public bool $paused = true;
    private int $clock;

    /** @var array<array{text: string, by: string, at: int}> */
    public array $log = [];

    private bool $confirmed = false;

    public function __construct(
        /** @var array<string, GamePlayer> $players clockwise, starting with the first speaker */
        public readonly array $players,
        public readonly GameOptions $options,
        int $startedAt,
    ) {
        $this->speaker = (string) array_key_first($this->players);
        $this->tradeGoods = array_fill_keys(array_keys(self::CARDS), 0);
        $this->zeroToken = $this->naalu();
        $this->seconds = array_fill_keys(array_keys($this->players), 0);
        $this->clock = $startedAt;
    }

    public function apply(array $action, bool $confirmed): void
    {
        if ($this->phase == GamePhase::FINISHED) {
            throw GameException::invalid('This game is over. Undo the last action if you want to change something.');
        }

        $this->confirmed = $confirmed;
        $this->advanceClock($action['at']);

        $text = match ($action['type'] ?? null) {
            'pick_card' => $this->pickCard($this->player($action), $this->card($action)),
            'return_card' => $this->returnCard($this->card($action)),
            'set_zero' => $this->setZeroToken($this->player($action)),
            'next_phase' => $this->nextPhase($action),
            'play_card' => $this->playCard($this->card($action)),
            'ready_card' => $this->readyCard($this->card($action)),
            'end_turn' => $this->endTurn($this->player($action), $action),
            'pass' => $this->pass($this->player($action), $action),
            'set_turn' => $this->setTurn($this->player($action)),
            'set_speaker' => $this->setSpeaker($this->player($action)),
            'reveal' => $this->reveal(Objective::find($action['objective'] ?? '')),
            'hide' => $this->hide(Objective::find($action['objective'] ?? '')),
            'score' => $this->score($this->player($action), Objective::find($action['objective'] ?? '')),
            'unscore' => $this->unscore($this->player($action), Objective::find($action['objective'] ?? '')),
            'token' => $this->moveToken($action['token'] ?? '', $this->playerOrNull($action)),
            'support' => $this->giveSupport($this->player($action, 'from'), $this->playerOrNull($action)),
            'points' => $this->changePoints($this->player($action), (int) ($action['amount'] ?? 0), $action['note'] ?? ''),
            'remove_points' => $this->removePoints((int) ($action['points'] ?? -1)),
            'eliminate' => $this->eliminate($this->player($action)),
            'pause' => $this->pause(),
            'resume' => $this->resume(),
            'finish' => $this->finish($action['winners'] ?? []),
            default => throw GameException::invalid('Unknown action'),
        };

        if (in_array($action['type'], self::CHANGES_POINTS)) {
            $this->updateReached();
        }
        $this->log[] = ['text' => $text, 'by' => $action['by'] ?? '', 'at' => $action['at']];
    }

    /* ---- Parameters ---- */

    private function player(array $action, string $key = 'player'): GamePlayer
    {
        $player = $this->players[$action[$key] ?? ''] ?? throw GameException::invalid('Choose a player');
        if (in_array($player->id, $this->eliminated)) {
            throw GameException::invalid($player->name . ' has been eliminated');
        }

        return $player;
    }

    private function playerOrNull(array $action): ?GamePlayer
    {
        return ($action['player'] ?? '') === '' ? null : $this->player($action);
    }

    private function card(array $action): int
    {
        $card = (int) ($action['card'] ?? 0);

        return isset(self::CARDS[$card]) ? $card : throw GameException::invalid('Choose a strategy card');
    }

    private function name(string $playerId): string
    {
        return $this->players[$playerId]->name;
    }

    /** @param array<string> $playerIds */
    private function names(array $playerIds, string $last = 'and'): string
    {
        $names = array_map(fn (string $id) => $this->name($id), array_values($playerIds));
        $final = array_pop($names);

        return empty($names) ? (string) $final : implode(', ', $names) . ' ' . $last . ' ' . $final;
    }

    private function confirm(string $question): void
    {
        if (! $this->confirmed) {
            throw new NeedsConfirmation($question);
        }
    }

    private function mustBeIn(GamePhase $phase): void
    {
        if ($this->phase != $phase) {
            throw GameException::invalid('This is only possible in the ' . $phase->value . ' phase');
        }
    }

    /* ---- Order of players ---- */

    /** Everyone still in the game, clockwise and starting with the given player @return array<string> */
    private function clockwiseFrom(string $playerId): array
    {
        $ids = array_keys($this->players);
        $start = (int) array_search($playerId, $ids);

        return array_values(array_diff([...array_slice($ids, $start), ...array_slice($ids, 0, $start)], $this->eliminated));
    }

    /** Lowest goes first */
    public function initiative(string $playerId): int
    {
        return $this->zeroToken === $playerId ? 0 : min([...$this->cardsOf($playerId), 99]);
    }

    /** @return array<string> */
    private function initiativeOrder(): array
    {
        $order = $this->clockwiseFrom($this->speaker);
        usort($order, fn (string $a, string $b) => $this->initiative($a) <=> $this->initiative($b));

        return $order;
    }

    /** @return array<string> in the order that matters in this phase */
    public function order(): array
    {
        $order = match ($this->phase) {
            GamePhase::STRATEGY => $this->clockwiseFrom($this->speaker),
            GamePhase::ACTION, GamePhase::STATUS => $this->initiativeOrder(),
            GamePhase::AGENDA => $this->votingOrder(),
            GamePhase::FINISHED => $this->finalRanking(),
        };

        return [...$order, ...array_values(array_diff($this->eliminated, $order))];
    }

    /** Starts left of the speaker, who always votes last @return array<string> */
    private function votingOrder(): array
    {
        $order = $this->clockwiseFrom($this->speaker);
        $order[] = array_shift($order);

        $argent = $this->playing(self::ARGENT);

        return $argent != null ? [$argent, ...array_values(array_diff($order, [$argent]))] : $order;
    }

    /** @return array<string> */
    private function finalRanking(): array
    {
        $order = array_keys($this->players);
        usort($order, fn (string $a, string $b) => [in_array($b, $this->winners), $this->points($b)]
            <=> [in_array($a, $this->winners), $this->points($a)]);

        return $order;
    }

    private function playing(string $faction): ?string
    {
        $player = array_find($this->players, fn (GamePlayer $p) => $p->faction === $faction);

        return $player == null || in_array($player->id, $this->eliminated) ? null : $player->id;
    }

    public function naalu(): ?string
    {
        return $this->playing(self::NAALU);
    }

    /* ---- Strategy phase ---- */

    public function cardsPerPlayer(): int
    {
        return count($this->players) <= 4 ? 2 : 1;
    }

    /** @return array<int> */
    public function cardsOf(string $playerId): array
    {
        $cards = array_keys($this->cards, $playerId, true);
        sort($cards);

        return $cards;
    }

    /** Who chooses the next strategy card */
    public function nextToPick(): ?string
    {
        $next = null;
        foreach ($this->clockwiseFrom($this->speaker) as $id) {
            $amount = count($this->cardsOf($id));
            if ($amount < $this->cardsPerPlayer() && ($next == null || $amount < count($this->cardsOf($next)))) {
                $next = $id;
            }
        }

        return $next;
    }

    private function pickCard(GamePlayer $player, int $card): string
    {
        $this->mustBeIn(GamePhase::STRATEGY);

        if (isset($this->cards[$card])) {
            throw GameException::invalid($this->name($this->cards[$card]) . ' already has ' . self::CARDS[$card]);
        }
        if (count($this->cardsOf($player->id)) >= $this->cardsPerPlayer()) {
            throw GameException::invalid($player->name . ' already has enough strategy cards');
        }
        $next = $this->nextToPick();
        if ($player->id !== $next) {
            $this->confirm('It\'s ' . $this->name((string) $next) . '\'s turn to choose a strategy card. Give it to ' . $player->name . ' anyway?');
        }

        $this->startClock();
        $this->cards[$card] = $player->id;
        $this->turnSeconds = 0;

        $tradeGoods = $this->tradeGoods[$card];

        return $player->name . ' chose ' . self::CARDS[$card]
            . ($tradeGoods > 0 ? ' and gained ' . $tradeGoods . ' trade good' . ($tradeGoods > 1 ? 's' : '') : '');
    }

    private function returnCard(int $card): string
    {
        $this->mustBeIn(GamePhase::STRATEGY);

        if (! isset($this->cards[$card])) {
            throw GameException::invalid('Nobody has ' . self::CARDS[$card]);
        }
        $name = $this->name($this->cards[$card]);
        unset($this->cards[$card]);

        return $name . ' gave back ' . self::CARDS[$card];
    }

    private function setZeroToken(GamePlayer $player): string
    {
        $this->mustBeIn(GamePhase::STRATEGY);

        if ($this->naalu() == null) {
            throw GameException::invalid('Nobody is playing the Naalu Collective');
        }
        $this->zeroToken = $player->id;

        return $player->name . ' has the Naalu "0" token';
    }

    private function startActionPhase(): string
    {
        $next = $this->nextToPick();
        if ($next != null) {
            throw GameException::invalid($this->name($next) . ' still has to choose a strategy card');
        }

        foreach (array_keys(self::CARDS) as $card) {
            $this->tradeGoods[$card] = isset($this->cards[$card]) ? 0 : $this->tradeGoods[$card] + 1;
        }

        $this->phase = GamePhase::ACTION;
        $this->startTurnOf($this->initiativeOrder()[0]);

        return 'The action phase of round ' . $this->round . ' started';
    }

    /* ---- Action phase ---- */

    private function startTurnOf(?string $playerId): void
    {
        $this->current = $playerId;
        $this->turnSeconds = 0;
        $this->turn++;
    }

    /** @param array<string> $order initiative order, including the player whose turn it was */
    private function nextTurn(array $order): void
    {
        $position = (int) array_search($this->current, $order);
        $order = [...array_slice($order, $position + 1), ...array_slice($order, 0, $position + 1)];
        $next = array_find($order, fn (string $id) => ! in_array($id, $this->passed) && ! in_array($id, $this->eliminated));

        $this->startTurnOf($next);
        if ($next == null) {
            $this->startStatusPhase();
        }
    }

    private function mustBeTurnOf(GamePlayer $player, array $action): void
    {
        $this->mustBeIn(GamePhase::ACTION);

        if ($this->current !== $player->id || (isset($action['turn']) && $action['turn'] != $this->turn)) {
            throw GameException::outdated();
        }
    }

    private function playCard(int $card): string
    {
        $this->mustBeIn(GamePhase::ACTION);

        $owner = $this->cards[$card] ?? throw GameException::invalid('Nobody has ' . self::CARDS[$card]);
        if (in_array($card, $this->playedCards)) {
            throw GameException::invalid(self::CARDS[$card] . ' has already been played');
        }
        if ($owner !== $this->current) {
            $this->confirm('It\'s not ' . $this->name($owner) . '\'s turn. Play ' . self::CARDS[$card] . ' anyway?');
        }

        $this->startClock();
        $this->playedCards[] = $card;

        return $this->name($owner) . ' played ' . self::CARDS[$card];
    }

    private function readyCard(int $card): string
    {
        $this->mustBeIn(GamePhase::ACTION);

        if (! in_array($card, $this->playedCards)) {
            throw GameException::invalid(self::CARDS[$card] . ' has not been played');
        }
        $this->playedCards = array_values(array_diff($this->playedCards, [$card]));

        return $this->name($this->cards[$card]) . ' can play ' . self::CARDS[$card] . ' again';
    }

    private function endTurn(GamePlayer $player, array $action): string
    {
        $this->mustBeTurnOf($player, $action);
        $this->startClock();
        $this->nextTurn($this->initiativeOrder());

        return $player->name . ' ended their turn';
    }

    private function pass(GamePlayer $player, array $action): string
    {
        $this->mustBeTurnOf($player, $action);

        $unplayed = array_diff($this->cardsOf($player->id), $this->playedCards);
        if (! empty($unplayed)) {
            $cards = implode(' and ', array_map(fn (int $card) => self::CARDS[$card], $unplayed));
            $this->confirm($player->name . ' has to play ' . $cards . ' before passing. Pass anyway?');
        }

        $this->startClock();
        $this->passed[] = $player->id;
        $this->nextTurn($this->initiativeOrder());

        return $player->name . ' passed' . ($this->current == null ? '. Everyone has passed, so the status phase started' : '');
    }

    private function setTurn(GamePlayer $player): string
    {
        $this->mustBeIn(GamePhase::ACTION);

        $this->passed = array_values(array_diff($this->passed, [$player->id]));
        $this->startTurnOf($player->id);

        return 'Changed the turn to ' . $player->name;
    }

    private function setSpeaker(GamePlayer $player): string
    {
        if ($this->speaker === $player->id) {
            throw GameException::invalid($player->name . ' already is the speaker');
        }
        $this->speaker = $player->id;

        return $player->name . ' is the new speaker';
    }

    private function eliminate(GamePlayer $player): string
    {
        $this->confirm($player->name . ' is out of the game? Only do this if they have no ground forces, no planets and nothing that can produce.');

        $order = $this->initiativeOrder();
        $clockwise = $this->clockwiseFrom($player->id);
        $this->eliminated[] = $player->id;

        $this->cards = array_filter($this->cards, fn (string $id) => $id !== $player->id);
        $this->playedCards = array_values(array_intersect($this->playedCards, array_keys($this->cards)));
        $this->supports = array_filter(
            $this->supports,
            fn (string $holder, string $from) => $holder !== $player->id && $from !== $player->id,
            ARRAY_FILTER_USE_BOTH,
        );
        if ($this->speaker === $player->id && isset($clockwise[1])) {
            $this->speaker = $clockwise[1];
        }
        if ($this->zeroToken === $player->id) {
            $this->zeroToken = null;
        }
        if ($this->current === $player->id) {
            $this->nextTurn($order);
        }

        return $player->name . ' was eliminated';
    }

    /* ---- Status and agenda phase ---- */

    private function nextPhase(array $action): string
    {
        // tapping twice shouldn't skip a phase
        if (($action['phase'] ?? '') !== $this->phase->value || (int) ($action['round'] ?? 0) !== $this->round) {
            throw GameException::outdated();
        }
        $this->startClock();

        return match ($this->phase) {
            GamePhase::STRATEGY => $this->startActionPhase(),
            GamePhase::ACTION => $this->endActionPhase(),
            GamePhase::STATUS => $this->endStatusPhase(),
            default => $this->startRound(),
        };
    }

    private function endActionPhase(): string
    {
        $this->confirm($this->names(array_diff($this->initiativeOrder(), $this->passed)) . ' didn\'t pass yet. Start the status phase anyway?');
        $this->startTurnOf(null);
        $this->startStatusPhase();

        return 'The status phase of round ' . $this->round . ' started';
    }

    private function startStatusPhase(): void
    {
        $this->phase = GamePhase::STATUS;
        $this->revealedNow = [];
        $this->statusPublic = [];
        $this->statusSecret = [];
        $this->statusPoints = $this->allPoints();
    }

    private function endStatusPhase(): string
    {
        $verdict = $this->verdict();
        if ($verdict != null && $verdict['reason'] != 'points') {
            $this->confirm('The game should end here. Continue anyway?');
        } elseif (empty($this->revealedNow) && ! $this->options->civilizedSociety()) {
            $this->confirm('Nobody has entered the new public objective yet. Continue anyway?');
        }

        if (! empty($this->reached)) {
            // initiative no longer matters if they decide to keep playing
            $this->reached = array_values(array_unique([$this->firstToWin(), ...$this->reached]));
        }

        if (! isset($this->tokens['custodians'])) {
            return $this->startRound();
        }
        $this->phase = GamePhase::AGENDA;

        return 'The agenda phase of round ' . $this->round . ' started';
    }

    private function startRound(): string
    {
        $this->round++;
        $this->phase = GamePhase::STRATEGY;
        $this->cards = [];
        $this->playedCards = [];
        $this->passed = [];
        $this->zeroToken = $this->naalu();
        $this->imperialScored = false;
        $this->turnSeconds = 0;

        return 'Round ' . $this->round . ' started';
    }

    /** Whether a status phase always includes revealing an objective */
    public function needsNewObjective(): bool
    {
        return $this->phase == GamePhase::STATUS
            && empty($this->revealedNow)
            && ! $this->options->civilizedSociety()
            && ! $this->outOfObjectives();
    }

    public function agendaIsNext(): bool
    {
        return $this->phase == GamePhase::STATUS && isset($this->tokens['custodians']);
    }

    /* ---- Objectives ---- */

    /** @return array<string> public objectives that are part of the original ten */
    private function normalObjectives(?int $stage = null): array
    {
        return array_filter(
            array_diff($this->revealed, $this->extra),
            fn (string $id) => $stage == null || Objective::find($id)->stage == $stage,
        );
    }

    private function outOfObjectives(): bool
    {
        return count($this->normalObjectives()) >= 2 * self::OBJECTIVES_PER_STAGE && empty($this->revealedNow);
    }

    private function reveal(Objective $objective): string
    {
        if (in_array($objective->id, $this->revealed)) {
            throw GameException::invalid($objective->name . ' has already been revealed');
        }

        if ($objective->isSecret()) {
            $this->extra[] = $objective->id;
            $this->revealed[] = $objective->id;

            return $objective->name . ' is now a public objective';
        }

        if ($this->phase == GamePhase::AGENDA) {
            // because of an agenda, so it doesn't replace one of the others
            $this->extra[] = $objective->id;
        } else {
            $this->checkReveal($objective);
        }

        $this->revealed[] = $objective->id;
        if ($this->phase == GamePhase::STATUS) {
            $this->revealedNow[] = $objective->id;
        }

        return $objective->name . ' was revealed';
    }

    private function checkReveal(Objective $objective): void
    {
        $firstStage = count($this->normalObjectives(1));

        if (count($this->normalObjectives($objective->stage)) >= self::OBJECTIVES_PER_STAGE) {
            $this->confirm('There usually are only ' . self::OBJECTIVES_PER_STAGE . ' objectives of stage ' . $objective->stage . ', and those have all been revealed. Add another one?');
            $this->extra[] = $objective->id;
        } elseif ($this->phase == GamePhase::STATUS && ! empty($this->revealedNow)) {
            $this->confirm('An objective has already been revealed in this status phase. Reveal another one?');
        } elseif ($objective->stage == 2 && $firstStage < self::OBJECTIVES_PER_STAGE && ! $this->options->civilizedSociety()) {
            $this->confirm('Only ' . $firstStage . ' of the ' . self::OBJECTIVES_PER_STAGE . ' stage 1 objectives have been revealed. Reveal one of stage 2 anyway?');
        }
    }

    private function hide(Objective $objective): string
    {
        if (! in_array($objective->id, $this->revealed)) {
            throw GameException::invalid($objective->name . ' has not been revealed');
        }
        // a secret objective can become secret again, but only for one player
        if (count($this->scored[$objective->id] ?? []) > ($objective->isSecret() ? 1 : 0)) {
            throw GameException::invalid($this->names($this->scored[$objective->id]) . ' already scored ' . $objective->name);
        }

        $without = fn (array $ids) => array_values(array_diff($ids, [$objective->id]));
        $this->revealed = $without($this->revealed);
        $this->extra = $without($this->extra);
        $this->revealedNow = $without($this->revealedNow);

        return $objective->name . ' was removed';
    }

    /** @return array<string> scored secret objectives, except those that have become public */
    public function secretsOf(string $playerId): array
    {
        return array_values(array_filter(
            array_keys($this->scored),
            fn (string $id) => in_array($playerId, $this->scored[$id])
                && Objective::find($id)->isSecret()
                && ! in_array($id, $this->revealed),
        ));
    }

    private function score(GamePlayer $player, Objective $objective): string
    {
        $scoredBy = $this->scored[$objective->id] ?? [];
        if (in_array($player->id, $scoredBy)) {
            throw GameException::invalid($player->name . ' already scored ' . $objective->name);
        }

        if (in_array($objective->id, $this->revealed)) {
            $this->scorePublic($player, $objective);
        } elseif ($objective->isSecret()) {
            $this->scoreSecret($player, $objective, $scoredBy);
        } else {
            throw GameException::invalid($objective->name . ' has not been revealed');
        }

        $this->scored[$objective->id] = [...$scoredBy, $player->id];

        return $player->name . ' scored ' . $objective->name . ' (' . $objective->points() . ')';
    }

    private function scorePublic(GamePlayer $player, Objective $objective): void
    {
        if ($this->phase == GamePhase::STATUS) {
            if (in_array($objective->id, $this->revealedNow)) {
                $this->confirm($objective->name . ' has only just been revealed, so it can be scored from the next round on. Score it anyway?');
            } elseif (($this->statusPublic[$player->id] ?? 0) >= 1 && ! $this->options->civilizedSociety()) {
                $this->confirm($player->name . ' already scored a public objective in this status phase. Score another one?');
            }
            $this->statusPublic[$player->id] = ($this->statusPublic[$player->id] ?? 0) + 1;
        } elseif ($this->canScoreWithImperial($player->id)) {
            $this->imperialScored = true;
        } else {
            $this->confirm('Public objectives are scored in the status phase or with Imperial. Score it anyway?');
        }
    }

    private function canScoreWithImperial(string $playerId): bool
    {
        return $this->phase == GamePhase::ACTION
            && ($this->cards[self::IMPERIAL] ?? null) === $playerId
            && in_array(self::IMPERIAL, $this->playedCards)
            && ! $this->imperialScored;
    }

    /** @param array<string> $scoredBy */
    private function scoreSecret(GamePlayer $player, Objective $objective, array $scoredBy): void
    {
        if (! empty($scoredBy)) {
            throw GameException::invalid($this->names($scoredBy) . ' already scored ' . $objective->name);
        }

        $isStatusSecret = $this->phase == GamePhase::STATUS && $objective->phase == 'status';
        if (count($this->secretsOf($player->id)) >= self::MAX_SECRETS) {
            $this->confirm($player->name . ' already scored ' . self::MAX_SECRETS . ' secret objectives. Score another one?');
        } elseif ($isStatusSecret && ($this->statusSecret[$player->id] ?? 0) >= 1) {
            $this->confirm($player->name . ' already scored a secret objective in this status phase. Score another one?');
        }

        if ($isStatusSecret) {
            $this->statusSecret[$player->id] = ($this->statusSecret[$player->id] ?? 0) + 1;
        }
    }

    private function unscore(GamePlayer $player, Objective $objective): string
    {
        $scoredBy = $this->scored[$objective->id] ?? [];
        if (! in_array($player->id, $scoredBy)) {
            throw GameException::invalid($player->name . ' has not scored ' . $objective->name);
        }
        $this->scored[$objective->id] = array_values(array_diff($scoredBy, [$player->id]));

        // so they can score something else instead
        $isPublic = in_array($objective->id, $this->revealed);
        if ($this->phase == GamePhase::STATUS && $isPublic) {
            $this->statusPublic[$player->id] = max(0, ($this->statusPublic[$player->id] ?? 0) - 1);
        } elseif ($this->phase == GamePhase::STATUS && $objective->phase == 'status') {
            $this->statusSecret[$player->id] = max(0, ($this->statusSecret[$player->id] ?? 0) - 1);
        } elseif ($isPublic && ($this->cards[self::IMPERIAL] ?? null) === $player->id) {
            $this->imperialScored = false;
        }

        return $player->name . ' did not score ' . $objective->name . ' after all';
    }

    /* ---- Other points ---- */

    /** @return array<string, string> names by id */
    public function availableTokens(): array
    {
        return in_array('zealous_orthodoxy', $this->options->galacticEvents)
            ? [...self::TOKENS, 'orthodoxy' => 'Zealous Orthodoxy (first with 2 secrets)']
            : self::TOKENS;
    }

    private function moveToken(string $token, ?GamePlayer $player): string
    {
        $name = $this->availableTokens()[$token] ?? throw GameException::invalid('Choose where the points come from');

        if ($player == null) {
            $previous = $this->tokens[$token] ?? throw GameException::invalid('Nobody has ' . $name);
            unset($this->tokens[$token]);

            return $this->name($previous) . ' no longer has ' . $name;
        }

        if (($this->tokens[$token] ?? null) === $player->id) {
            throw GameException::invalid($player->name . ' already has ' . $name);
        }
        if (isset($this->tokens[$token]) && in_array($token, ['custodians', 'orthodoxy'])) {
            $this->confirm($this->name($this->tokens[$token]) . ' already got the point for this. Give it to ' . $player->name . ' instead?');
        }
        $this->tokens[$token] = $player->id;

        return $player->name . ' got ' . $name . ' (1)';
    }

    private function giveSupport(GamePlayer $from, ?GamePlayer $to): string
    {
        if ($to == null) {
            $holder = $this->supports[$from->id] ?? throw GameException::invalid($from->name . ' already has their own Support for the Throne');
            unset($this->supports[$from->id]);

            return $this->name($holder) . ' lost the Support for the Throne of ' . $from->name;
        }
        if ($from->id === $to->id) {
            throw GameException::invalid('Nobody gets points for their own Support for the Throne');
        }
        if (isset($this->supports[$from->id])) {
            throw GameException::invalid($this->name($this->supports[$from->id]) . ' already has the Support for the Throne of ' . $from->name);
        }
        $this->supports[$from->id] = $to->id;

        return $to->name . ' got the Support for the Throne of ' . $from->name . ' (1)';
    }

    private function changePoints(GamePlayer $player, int $amount, string $note): string
    {
        if ($amount == 0 || abs($amount) > 10) {
            throw GameException::invalid('Choose how many points');
        }
        $note = mb_substr(trim($note), 0, 60) ?: 'Other';
        $this->otherPoints[count($this->log)] = ['player' => $player->id, 'amount' => $amount, 'note' => $note];

        return $player->name . ': ' . $note . ' (' . ($amount > 0 ? '+' : '') . $amount . ')';
    }

    private function removePoints(int $id): string
    {
        $points = $this->otherPoints[$id] ?? throw GameException::outdated();
        unset($this->otherPoints[$id]);

        return $this->name($points['player']) . ' no longer gets: ' . $points['note'] . ' (' . $points['amount'] . ')';
    }

    /** @return array<array{label: string, points: int, undo: array}> where the points of a player come from */
    public function pointsFrom(string $playerId): array
    {
        $sources = [];
        foreach ($this->scored as $id => $players) {
            if (in_array($playerId, $players)) {
                $objective = Objective::find($id);
                $sources[] = [
                    'label' => $objective->name . ($objective->isSecret() ? ' (secret)' : ''),
                    'points' => $objective->points(),
                    'undo' => ['type' => 'unscore', 'objective' => $id, 'player' => $playerId],
                ];
            }
        }
        foreach (array_keys($this->tokens, $playerId, true) as $token) {
            $sources[] = [
                'label' => $this->availableTokens()[$token],
                'points' => 1,
                'undo' => ['type' => 'token', 'token' => $token],
            ];
        }
        foreach (array_keys($this->supports, $playerId, true) as $from) {
            $sources[] = [
                'label' => 'Support for the Throne (' . $this->name($from) . ')',
                'points' => 1,
                'undo' => ['type' => 'support', 'from' => $from],
            ];
        }
        foreach ($this->otherPoints as $id => $other) {
            if ($other['player'] === $playerId) {
                $sources[] = [
                    'label' => $other['note'],
                    'points' => $other['amount'],
                    'undo' => ['type' => 'remove_points', 'points' => $id],
                ];
            }
        }

        return $sources;
    }

    public function points(string $playerId): int
    {
        $points = max(0, array_sum(array_column($this->pointsFrom($playerId), 'points')));

        // nobody can have more than the last space of the track, unless the number of points decides who wins
        return $this->options->civilizedSociety() ? $points : min($points, $this->options->target);
    }

    /** @return array<string, int> */
    private function allPoints(): array
    {
        return array_combine(array_keys($this->players), array_map($this->points(...), array_keys($this->players)));
    }

    /* ---- End of the game ---- */

    /** Players, or teams in an alliance game @return array<string, array<string>> player ids */
    public function groups(): array
    {
        $groups = [];
        foreach ($this->players as $player) {
            if (! in_array($player->id, $this->eliminated)) {
                $groups[$this->groupOf($player->id)][] = $player->id;
            }
        }

        return $groups;
    }

    private function groupOf(string $playerId): string
    {
        return $this->options->alliance ? 'Team ' . $this->players[$playerId]->team : $playerId;
    }

    /**
     * @param array<string> $group
     * @param array<string, int> $points
     */
    private function hasEnoughPoints(array $group, array $points): bool
    {
        $groupPoints = array_map(fn (string $id) => $points[$id], $group);

        return max($groupPoints) >= $this->options->target
            && (! $this->options->alliance || min($groupPoints) >= min(GameOptions::ALLY_TARGET, $this->options->target));
    }

    private function updateReached(): void
    {
        $points = $this->allPoints();
        $enough = array_keys(array_filter($this->groups(), fn (array $group) => $this->hasEnoughPoints($group, $points)));

        // keep the order in which they got there
        $stillEnough = array_values(array_intersect($this->reached, $enough));
        $this->reached = [...$stillEnough, ...array_values(array_diff($enough, $stillEnough))];
    }

    /**
     * Everyone scores in initiative order in the status phase, no matter in which order they enter it.
     *
     * @return string key of the group
     */
    private function firstToWin(): string
    {
        $groups = $this->groups();
        $points = $this->statusPoints;

        $wonEarlier = array_find(
            $this->reached,
            fn (string $key) => $this->phase != GamePhase::STATUS || $this->hasEnoughPoints($groups[$key], $points),
        );
        if ($wonEarlier != null) {
            return $wonEarlier;
        }

        foreach ($this->initiativeOrder() as $id) {
            $points[$id] = $this->points($id);
            if ($this->hasEnoughPoints($groups[$this->groupOf($id)], $points)) {
                return $this->groupOf($id);
            }
        }

        return $this->reached[0];
    }

    /**
     * Whether the game is over, or about to be.
     *
     * @return ?array{reason: string, winners: array<string>, now: bool, text: string} no winners if players have to decide
     */
    public function verdict(): ?array
    {
        $groups = $this->groups();
        if (count($groups) == 1) {
            $winners = array_values($groups)[0];

            return $this->winBy('last', $winners, $this->names($winners) . ' won, because everyone else has been eliminated.');
        }

        if ($this->options->civilizedSociety()) {
            return $this->verdictForCivilizedSociety();
        }

        if (! empty($this->reached)) {
            $winners = $groups[$this->firstToWin()];

            return $this->winBy('points', $winners, $this->names($winners) . ' won with ' . $this->pointsText($winners) . '.' . $this->othersToCheck($winners));
        }

        if ($this->phase == GamePhase::STATUS && $this->outOfObjectives()) {
            $text = 'There are no objectives left to reveal, so the game ends as soon as everyone has scored. Most points win';
            $best = $this->groupsWithMostPoints();

            return $this->options->alliance
                ? $this->winBy('objectives', [], $text . '.')
                // in initiative order
                : $this->winBy('objectives', $best[0], $text . ', and the lowest initiative if it\'s a tie. Right now that\'s ' . $this->names($best[0]) . '.');
        }

        return null;
    }

    private function verdictForCivilizedSociety(): ?array
    {
        if (empty($this->reached)) {
            return null;
        }
        if ($this->phase != GamePhase::STATUS) {
            $players = array_merge(...array_map(fn (string $key) => $this->groups()[$key], $this->reached));

            return $this->winBy('civilized', [], $this->names($players) . ' reached ' . $this->options->target . ' points. Civilized Society: the game ends after the next status phase, and most points win.', false);
        }

        $best = $this->groupsWithMostPoints();
        $text = 'Civilized Society: the game ends as soon as everyone has scored. ';

        return count($best) == 1 && ! $this->options->alliance
            ? $this->winBy('civilized', $best[0], $text . 'Right now ' . $this->names($best[0]) . ' has the most points.')
            : $this->winBy('civilized', [], $text . 'If it\'s a tie, add up the influence of all your planets and your trade goods: the highest total wins.');
    }

    /** @param array<string> $winners */
    private function winBy(string $reason, array $winners, string $text, bool $now = true): array
    {
        return ['reason' => $reason, 'winners' => $winners, 'now' => $now, 'text' => $text];
    }

    /** @param array<string> $playerIds */
    private function pointsText(array $playerIds): string
    {
        return implode(' and ', array_map(fn (string $id) => (string) $this->points($id), $playerIds)) . ' points';
    }

    /** @return array<array<string>> in initiative order if it's a tie */
    private function groupsWithMostPoints(): array
    {
        $sums = [];
        foreach ($this->initiativeOrder() as $id) {
            $sums[$this->groupOf($id)] = ($sums[$this->groupOf($id)] ?? 0) + $this->points($id);
        }

        return array_map(fn (string $key) => $this->groups()[$key], array_keys($sums, max($sums), true));
    }

    /** Players who score earlier than the winner, but haven't entered anything @param array<string> $winners */
    private function othersToCheck(array $winners): string
    {
        if ($this->phase != GamePhase::STATUS) {
            return '';
        }

        $order = $this->initiativeOrder();
        $positions = array_map(fn (string $id) => (int) array_search($id, $order), $winners);
        $earlier = array_filter(
            array_slice($order, 0, max($positions)),
            fn (string $id) => ! in_array($id, $winners)
                && ($this->statusPublic[$id] ?? 0) + ($this->statusSecret[$id] ?? 0) == 0,
        );

        return empty($earlier) ? '' : ' Check this first: ' . $this->names($earlier) . ' would score before them, but nothing has been entered yet.';
    }

    /** @param array<string> $winners */
    private function finish(array $winners): string
    {
        $verdict = $this->verdict();
        if (empty($winners) && $verdict != null && $verdict['now']) {
            $winners = $verdict['winners'];
        }
        if (empty($winners) || ! empty(array_diff($winners, array_keys($this->players)))) {
            throw GameException::invalid('Choose who won the game');
        }

        $groups = array_map($this->groupOf(...), $winners);
        $this->winners = array_values(array_filter(
            array_keys($this->players),
            fn (string $id) => in_array($this->groupOf($id), $groups),
        ));
        $this->phase = GamePhase::FINISHED;
        $this->current = null;

        return $this->names($this->winners) . ' won the game';
    }

    /* ---- Clock ---- */

    /** Whose time is running */
    public function thinking(): ?string
    {
        return match ($this->phase) {
            GamePhase::STRATEGY => $this->nextToPick(),
            GamePhase::ACTION => $this->current,
            default => null,
        };
    }

    public function advanceClock(int $now): void
    {
        $seconds = max(0, $now - $this->clock);
        $this->clock = max($this->clock, $now);

        if ($this->paused || $this->phase == GamePhase::FINISHED) {
            return;
        }

        $player = $this->thinking();
        if ($player != null) {
            $this->seconds[$player] += $seconds;
        } else {
            $this->tableSeconds += $seconds;
        }
        $this->turnSeconds += $seconds;
    }

    /** If someone forgot to turn it on again after a break */
    private function startClock(): void
    {
        $this->paused = false;
    }

    private function pause(): string
    {
        if ($this->paused) {
            throw GameException::invalid('The clock isn\'t running');
        }
        $this->paused = true;

        return 'Paused the clock';
    }

    private function resume(): string
    {
        $this->paused = false;

        return 'Started the clock';
    }
}
