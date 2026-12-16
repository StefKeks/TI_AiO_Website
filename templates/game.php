<?php
    /** @var \App\Draft\Draft $draft */
    /** @var array $game */
    $seats = array_values($draft->players);
    usort($seats, fn ($a, $b) => (int) $a->pickedPosition <=> (int) $b->pickedPosition);
    $alliance = $draft->settings->allianceMode;

    $page = 'game';
    $title = 'Game: ' . $draft->settings->name . ' | TI4 - Milty Draft';
    $styles = ['game'];
    $heading = $draft->settings->name;
    $subtitle = 'Game tracker';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="game">
        <div class="content-wrap">
            <div class="page-tools">
                <button type="button" class="small show-qr"><?= \App\Http\Navigation::icon('qr') ?> QR code</button>
                <button type="button" class="small" id="toggle-sound"><?= \App\Http\Navigation::icon('sound') ?> <span></span></button>
                <button type="button" class="small" id="toggle-push" hidden><?= \App\Http\Navigation::icon('bell') ?> <span></span></button>
                <button type="button" class="small" id="toggle-wake-lock">Keep screen on</button>
                <button type="button" class="small only-started" id="toggle-all"></button>
                <button type="button" class="small only-started" id="toggle-clock"></button>
                <button type="button" class="small only-started" id="end-game">End the game</button>
            </div>
            <p id="spectator-help" class="notice" style="display: none">You're watching. To enter something, claim your name on the <a href="<?= url('d/' . $draft->id) ?>">draft page</a> first.</p>

            <div id="not-started" class="card reading">
                <?php if (! $draft->isDone) : ?>
                    <p>The game can start as soon as the <a href="<?= url('d/' . $draft->id) ?>">draft</a> is done.</p>
                <?php else : ?>
                    <h2>Ready to play?</h2>
                    <p>Everything from the draft is already here. Players sit in this order, clockwise:</p>
                    <ol class="seats">
                        <?php foreach ($seats as $i => $player) : ?>
                            <li>
                                <strong><?= htmlspecialchars($player->name, double_encode: false) ?></strong>: <?= htmlspecialchars((string) $player->pickedFaction) ?><?= $i == 0 ? ' (speaker)' : '' ?><?= $alliance ? ', team ' . $player->team : '' ?>
                            </li>
                        <?php endforeach; ?>
                    </ol>
                    <form id="start-form">
                        <p class="line">
                            <label for="target">Victory points to win</label>
                            <input type="number" id="target" min="5" max="20" value="<?= $alliance ? 14 : 10 ?>" />
                        </p>
                        <?php if ($alliance) : ?>
                            <p>In an alliance game, one of you needs this many points, and the other one at least <?= \App\Game\GameOptions::ALLY_TARGET ?>.</p>
                        <?php endif; ?>
                        <p><label class="check" for="clock"><input type="checkbox" id="clock" checked /> Show how long everyone is thinking</label></p>
                        <p><button type="submit">Start the game</button></p>
                    </form>
                    <p id="claim-first">One of the players has to start the game. To do that on this device, claim your name on the <a href="<?= url('d/' . $draft->id) ?>">draft page</a> first.</p>
                <?php endif; ?>
            </div>

            <div id="started" style="display: none">
                <div id="verdict"></div>
                <div id="phase"></div>

                <section id="players-section">
                    <h3>Players</h3>
                    <div id="players"></div>
                </section>

                <section id="objectives-section">
                    <h3>Public objectives</h3>
                    <p id="objective-help"></p>
                    <div id="objectives"></div>
                    <div id="add-objective" class="line"></div>
                </section>

                <?php $settings = $draft->settings; include 'templates/galactic-events.php'; ?>

                <details id="log">
                    <summary>Everything that happened</summary>
                    <p id="total-clock"></p>
                    <ul id="log-entries"></ul>
                    <p><button type="button" class="small" id="start-over">Start over</button></p>
                </details>
            </div>
        </div>
    </main>

    <div id="bar" class="bottom-bar only-started" style="display: none">
        <div id="bar-text" role="status"></div>
        <div id="bar-buttons"></div>
        <div id="bar-footer">
            <span id="connection">No connection. </span>
            <span id="last-action"></span>
            <button type="button" id="undo" class="small plain">Undo</button>
        </div>
    </div>

    <dialog id="player-dialog">
        <button type="button" class="close plain" aria-label="Close">&times;</button>
        <div id="player-dialog-content"></div>
    </dialog>
    <dialog id="finish-dialog">
        <button type="button" class="close plain" aria-label="Close">&times;</button>
        <h3>End the game</h3>
        <div id="finish-content"></div>
    </dialog>
    <dialog id="question-dialog">
        <p id="question"></p>
        <div id="question-buttons" class="line"></div>
    </dialog>
    <datalist id="point-reasons">
        <option value="Imperial: Mecatol Rex"></option>
        <option value="Agenda"></option>
        <option value="Relic"></option>
        <option value="Action card"></option>
        <?php if (in_array('monuments_to_the_ages', $draft->settings->galacticEvents)) : ?><option value="Monument"></option><?php endif; ?>
        <?php if (in_array('total_war', $draft->settings->galacticEvents)) : ?><option value="Total War"></option><?php endif; ?>
    </datalist>

    <script>
        window.draft_id = <?= json_encode($draft->id) ?>;
        window.push_key = <?= json_encode(\App\Push\PushKeys::publicKey()) ?>;
        window.table_admins = <?= json_encode($draft->secrets->tableAdmins) ?>;
        window.seat_order = <?= json_encode(array_map(fn ($p) => $p->id->value, $seats)) ?>;
        window.game_data = <?= json_encode($game, JSON_HEX_TAG) ?>;
        window.objectives = <?= json_encode(array_values(array_map(fn ($o) => $o->toArray(), \App\Game\Objective::all())), JSON_HEX_TAG) ?>;
        window.routes = {
            "data": "<?= url('api/game/' . $draft->id) ?>",
            "start": "<?= url('api/game/' . $draft->id . '/start') ?>",
            "action": "<?= url('api/game/' . $draft->id . '/action') ?>",
            "delete": "<?= url('api/game/' . $draft->id . '/delete') ?>",
            "draft": "<?= url('d/') ?>",
            "push": "<?= url('api/push') ?>",
            "faction_images": "<?= url('img/factions/ti_') ?>"
        };
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/turn-sound.js') ?>"></script>
    <script src="<?= asset_url('js/push.js') ?>"></script>
    <script src="<?= asset_url('js/game.js') ?>"></script>
</body>
</html>
