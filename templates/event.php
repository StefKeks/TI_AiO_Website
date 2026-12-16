<?php
    /** @var \App\Event\Event $event */
    $multipleTables = count($event->tables) > 1;
    $perTable = $event->bans->scope == \App\Event\VoteScope::TABLE;
    $canSplit = $multipleTables && ! $perTable;
    $splitTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::SPLIT;
    $splitLastTies = $canSplit && $event->bans->tieBreak == \App\Event\TieBreak::BOTH;
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $event->settings->name ?> | TI4 - Milty Draft</title>
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/event.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:ital,wght@0,300;0,600;1,300&family=Staatliches&display=swap" rel="stylesheet">

    <meta property="og:image" content="<?= asset_url('og.png') ?>" />

    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
</head>

<body>
    <div class="container" id="event">
        <h1><?= $event->settings->name ?></h1>
        <h2>Milty Draft</h2>

        <div class="content-wrap">
            <div class="event-box">
                <p id="event-status" role="status"></p>
                <p>
                    <button type="button" id="copy-link">Copy link to share</button>
                    <button type="button" class="show-qr">Show QR code</button>
                    <a class="btn small" href="<?= url('e/' . $event->id . '/overview') ?>">Overview of all tables</a>
                    <button type="button" id="close-voting">Close voting now</button>
                </p>
            </div>

            <h3><?= $multipleTables ? 'Find your table' : 'Players' ?></h3>
            <div id="event-tables"></div>

            <?php
                $settings = $event->settings;
                // without a vote, drawn events are in this list as well
                $galacticEventsTitle = $event->bans->enabled() ? 'Forced Galactic Events' : 'Galactic Events';
                include 'templates/galactic-events.php';
            ?>

            <?php if ($event->bans->enabled()) : ?>
                <div id="ballot">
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

            <div id="event-session">
                <h3>Passkey</h3>
                <p id="my-passkeys"></p>
                <form id="restore-form">
                    <p>Switching to another device? Enter your passkey there to continue.</p>
                    <p>
                        <input type="text" name="secret" placeholder="Passkey" aria-label="Passkey" autocomplete="off" />
                        <button type="submit" class="small">Restore</button>
                    </p>
                </form>
            </div>
        </div>
    </div>

    <?php include 'templates/claim-popup.php'; ?>

    <div class="popup" id="error-popup">
        <div class="content">
            <p id="error-message"></p>
            <p><button type="button" id="close-error">Ok</button></p>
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
    <script src="<?= asset_url('js/claim.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/event.js') ?>"></script>
    <script>remember_page('event', event_data.id, $('h1').first().text());</script>
</body>
</html>
