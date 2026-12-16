<?php
    /** @var \App\Event\Event $event */
    $multipleTables = count($event->tables) > 1;
    $perTable = $event->bans->scope == \App\Event\VoteScope::TABLE;
    $canSplit = $multipleTables && ! $perTable;
    $splitTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::SPLIT;
    $splitLastTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::BOTH;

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
                    <button type="button" id="close-voting">Close voting now</button>
                </div>
            </div>

            <h2><?= $multipleTables ? 'Tables' : 'Players' ?></h2>
            <div id="event-tables"></div>

            <?php
                $settings = $event->settings;
                // without a vote, drawn events are in this list as well
                $galacticEventsTitle = $event->bans->enabled() ? 'Forced Galactic Events' : 'Galactic Events';
                include 'templates/galactic-events.php';
            ?>

            <?php if ($event->bans->enabled()) : ?>
                <div id="ballot" class="card">
                    <h3>Your vote</h3>
                    <p>
                        Choose <strong><?= $event->bans->ballotSize() ?></strong> factions, the one you want to get rid of the most goes first.
                        The first <?= $event->bans->count == 1 ? 'one is your ban vote' : $event->bans->count . ' are your ban votes' ?>.
                        The last <?= \App\Event\BanSettings::BACKUP_VOTES ?> are backups<?= $splitTies ? '' : ', they only count if there is a tie' ?>.
                    </p>
                    <?php if ($splitTies) : ?>
                        <p>If there is a tie, the tied factions are divided over the tables. Backups decide which table comes first.</p>
                    <?php elseif ($splitLastTies) : ?>
                        <p>If factions are still tied after counting the backups, they are divided over the tables.</p>
                    <?php endif; ?>
                    <p>
                        <?= $perTable && $multipleTables ? 'Your vote only counts for your own table.' : 'Everyone votes together.' ?>
                        Votes are saved without your name. Others can see that you voted, but not what you voted for. You can't change your vote afterwards.
                    </p>

                    <?php if (! empty($event->proposedGalacticEvents)) : ?>
                        <div class="galactic-events">
                            <h3>Galactic event<?= count($event->proposedGalacticEvents) > 1 ? 's' : '' ?> drawn at random</h3>
                            <p>Should this be used? It's declined if there is a tie.</p>
                            <?php foreach ($event->proposedGalacticEvents as $id) : ?>
                                <?php $galacticEvent = \App\TwilightImperium\GalacticEvent::all()[$id]; ?>
                                <fieldset class="event-vote" data-id="<?= $id ?>">
                                    <legend><?= htmlspecialchars($galacticEvent->name) ?> (complexity <?= $galacticEvent->complexity ?>)</legend>
                                    <p><?= implode('<br />', array_map('htmlspecialchars', $galacticEvent->effect)) ?></p>
                                    <?php if ($galacticEvent->draftNote != null) : ?>
                                        <p><strong>Note:</strong> <?= htmlspecialchars($galacticEvent->draftNote) ?></p>
                                    <?php endif; ?>
                                    <label><input type="radio" name="event_<?= $id ?>" value="accept" /> Accept</label>
                                    <label><input type="radio" name="event_<?= $id ?>" value="decline" /> Decline</label>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <h3>Faction ban</h3>
                    <?php endif; ?>

                    <ol id="ranking"></ol>
                    <p><button type="button" id="submit-vote" disabled>Submit vote</button></p>

                    <div id="ballot-factions">
                        <?php foreach ($event->votableFactions() as $faction) : ?>
                            <button type="button" class="ballot-faction" aria-pressed="false" data-faction="<?= htmlspecialchars($faction->name) ?>">
                                <span class="rank"></span>
                                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" />
                                <?= htmlspecialchars($faction->name) ?>
                            </button>
                        <?php endforeach; ?>
                    </div>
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
            "restore": "<?= url('api/event/restore') ?>",
            "draft": "<?= url('d/') ?>"
        };
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/claim.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/event.js') ?>"></script>
    <script>remember_page('event', event_data.id, $('h1').first().text());</script>
</body>
</html>
