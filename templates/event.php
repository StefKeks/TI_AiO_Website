<?php
    /** @var \App\Event\Event $event */
    $multipleTables = count($event->tables) > 1;
    $perTable = $event->bans->scope == \App\Event\VoteScope::TABLE;
    $canSplit = $multipleTables && ! $perTable;
    $splitTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::SPLIT;
    $splitLastTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::BOTH;
    $mode = $event->bans->mode;
    $size = $event->bans->ballotSize();
    $number = $event->bans->count;

    $page = 'event';
    $title = $event->settings->name . ' | TI4 - Milty Draft';
    $styles = ['event'];
    $heading = $event->settings->name;
    $subtitle = $multipleTables ? 'Find your table' : 'Before the draft';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="event">
        <div class="content-wrap">
            <div class="card">
                <p id="event-status" role="status"></p>
                <div class="buttons">
                    <button type="button" class="quiet" id="copy-link">Copy link to share</button>
                    <button type="button" class="quiet show-qr">Show QR code</button>
                    <?php if ($mode == \App\Event\BanMode::TURNS) : ?>
                        <button type="button" class="quiet" id="toggle-sound"><?= \App\Http\Navigation::icon('sound') ?> <span></span></button>
                    <?php endif; ?>
                    <button type="button" id="lock-tables">Lock in all tables</button>
                    <button type="button" id="close-voting">Close voting now</button>
                </div>
            </div>

            <h2><?= $multipleTables ? 'Tables' : 'Players' ?></h2>
            <div id="event-tables"></div>

            <?php
                $settings = $event->settings;
                // without a vote, drawn events are in this list as well
                if ($event->bans->enabled()) {
                    $galacticEventsTitle = 'Galactic events that are always in play';
                }
                include 'templates/galactic-events.php';
            ?>

            <?php if ($event->bans->enabled()) : ?>
                <div id="ballot" class="card">
                    <h3 id="ballot-title"><?= $mode->isVote() ? 'Your vote' : 'Bans' ?></h3>
                    <?php if ($mode->isVote()) : ?>
                        <?php if ($event->factionPool !== null) : ?>
                            <p>
                                These <strong><?= count($event->factionPool) ?> factions</strong> were drawn for the draft.
                                <strong><?= $number == 1 ? 'One of them gets' : $number . ' of them get' ?> banned</strong>,
                                and you draft from the other <?= count($event->factionPool) - $number ?>.
                            </p>
                        <?php endif; ?>
                        <p>
                            Choose <strong><?= $size ?></strong> factions, the one you want to get rid of the most goes first.
                            <?php if ($mode == \App\Event\BanMode::WEIGHTED) : ?>
                                It gets <?= 2 * $size + 1 ?> points, every one after that 2 less.
                                The <?= $number == 1 ? 'faction' : $number . ' factions' ?> with the most points <?= $number == 1 ? 'is' : 'are' ?> banned.
                            <?php else : ?>
                                The first <?= $number == 1 ? 'one is your ban vote' : $number . ' are your ban votes' ?>.
                                The last <?= \App\Event\BanSettings::BACKUP_VOTES ?> are backups<?= $splitTies ? '' : ', they only count if there is a tie' ?>.
                            <?php endif; ?>
                        </p>
                        <?php if ($splitTies) : ?>
                            <p>If there is a tie, the tied factions are divided over the tables.<?= $mode == \App\Event\BanMode::VOTE ? ' Backups decide which table comes first.' : '' ?></p>
                        <?php elseif ($splitLastTies) : ?>
                            <p>If factions are still tied after counting <?= $mode == \App\Event\BanMode::VOTE ? 'the backups' : 'how many players have chosen them' ?>, they are divided over the tables.</p>
                        <?php endif; ?>
                        <p>
                            <?= $perTable && $multipleTables ? 'Your vote only counts for your own table.' : 'Everyone votes together.' ?>
                            Votes are saved without your name. Others can see that you voted, but not what you voted for. You can't change your vote afterwards.
                        </p>
                    <?php else : ?>
                        <p>
                            These <strong><?= count($event->factionPool ?? []) ?> factions</strong> were drawn for the draft.
                            <strong>Everyone bans <?= $number == 1 ? 'one' : $number ?></strong>, and you draft from what's left.
                            <?= ! $multipleTables ? '' : ($perTable ? 'Bans only count for your own table.' : 'Bans count for all tables.') ?>
                        </p>
                        <?php if ($mode == \App\Event\BanMode::SECRET) : ?>
                            <p>Nobody sees what you ban, it's saved without your name. The banned factions are shown when everyone is done. If several players ban the same one, there's more left to draft.</p>
                        <?php endif; ?>
                        <p id="ban-turn" role="status"></p>
                    <?php endif; ?>

                    <?php if (! empty($event->proposedGalacticEvents)) : ?>
                        <div class="galactic-events">
                            <h4><?= count($event->proposedGalacticEvents) > 1 ? 'Do you want to play with these galactic events?' : 'Do you want to play with this galactic event?' ?></h4>
                            <p class="help">Drawn at random. Only used if more players accept than decline, so not if there is a tie.</p>
                            <?php foreach ($event->proposedGalacticEvents as $id) : ?>
                                <?php $galacticEvent = \App\TwilightImperium\GalacticEvent::all()[$id]; ?>
                                <fieldset class="event-vote" data-id="<?= $id ?>" aria-label="<?= htmlspecialchars($galacticEvent->name) ?>">
                                    <p class="event-title"><?php include 'templates/galactic-event-title.php'; ?></p>
                                    <p class="event-summary"><?= htmlspecialchars($galacticEvent->summary) ?></p>
                                    <div class="answers">
                                        <label><input type="radio" name="event_<?= $id ?>" value="accept" /> Accept</label>
                                        <label><input type="radio" name="event_<?= $id ?>" value="decline" /> Decline</label>
                                    </div>
                                    <details class="event-more">
                                        <summary>What exactly does it do?</summary>
                                        <?php include 'templates/galactic-event-effect.php'; ?>
                                    </details>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <h4 class="voting-only">Which factions do you want to ban?</h4>
                    <?php endif; ?>

                    <div class="voting-only">
                        <ol id="ranking"></ol>
                        <p class="buttons">
                            <button type="button" id="submit-vote" disabled><?= $mode->isVote() ? 'Submit vote' : 'Ban' ?></button>
                            <?php if (! $mode->isVote()) : ?>
                                <button type="button" class="quiet" id="pass-vote">Ban nobody</button>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div id="ballot-factions">
                        <?php foreach ($event->votableFactions() as $faction) : ?>
                            <button type="button" class="ballot-faction" aria-pressed="false" data-faction="<?= htmlspecialchars($faction->name) ?>">
                                <span class="rank"></span>
                                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" />
                                <span class="name"><?= htmlspecialchars($faction->name) ?> <small class="banned-by"></small></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="help">Not sure about a faction? Everything about each one is in the <a target="_blank" rel="noopener" href="<?= url('rules') ?>">rules overview</a>, under "Factions".</p>
                </div>
            <?php endif; ?>

            <div id="event-session" class="card">
                <h3>Passkey</h3>
                <p id="my-passkeys"></p>
                <form id="restore-form">
                    <p>Switching to another device? Enter your passkey there to continue.</p>
                    <div class="inline-form">
                        <input type="text" name="secret" placeholder="Passkey" aria-label="Passkey" autocomplete="off" />
                        <button type="submit">Continue</button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <?php include 'templates/claim-popup.php'; ?>

    <div class="popup" id="error-popup">
        <div class="content">
            <p id="error-message"></p>
            <div class="buttons"><button type="button" id="close-error">Ok</button></div>
        </div>
    </div>

    <script>
        window.event_data = <?= json_encode($event->toPublicArray(), JSON_HEX_TAG) ?>;
        window.routes = {
            "data": "<?= url('api/event/' . $event->id) ?>",
            "claim": "<?= url('api/event/claim') ?>",
            "vote": "<?= url('api/event/vote') ?>",
            "table_admin": "<?= url('api/table-admin') ?>",
            "close": "<?= url('api/event/close') ?>",
            "swap": "<?= url('api/event/swap') ?>",
            "lock": "<?= url('api/event/lock') ?>",
            "restore": "<?= url('api/event/restore') ?>",
            "draft": "<?= url('d/') ?>"
        };
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/claim.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/turn-sound.js') ?>"></script>
    <script src="<?= asset_url('js/event.js') ?>"></script>
    <script>remember_page('event', event_data.id, $('h1').first().text());</script>
</body>
</html>
