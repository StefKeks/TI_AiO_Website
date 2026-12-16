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
    $subtitle = $multipleTables ? t('Find your table') : t('Before the draft');
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="event">
        <div class="content-wrap">
            <div class="card">
                <p id="event-status" role="status"></p>
                <div class="buttons">
                    <button type="button" class="quiet" id="copy-link"><?= t('Copy link to share') ?></button>
                    <button type="button" class="quiet show-qr"><?= t('Show QR code') ?></button>
                    <?php if ($mode == \App\Event\BanMode::TURNS) : ?>
                        <button type="button" class="quiet" id="toggle-sound"><?= \App\Http\Navigation::icon('sound') ?> <span></span></button>
                    <?php endif; ?>
                    <button type="button" id="lock-tables"><?= t('Lock in all tables') ?></button>
                    <button type="button" id="close-voting"><?= t('Close voting now') ?></button>
                </div>
            </div>

            <h2><?= $multipleTables ? t('Tables') : t('Players') ?></h2>
            <div id="event-tables"></div>

            <?php
                $settings = $event->settings;
                // without a vote, drawn events are in this list as well
                if ($event->bans->enabled()) {
                    $galacticEventsTitle = t('Galactic events that are always in play');
                }
                include 'templates/galactic-events.php';
            ?>

            <?php if ($event->bans->enabled()) : ?>
                <div id="ballot" class="card">
                    <h3 id="ballot-title"><?= $mode->isVote() ? t('Your vote') : t('Bans') ?></h3>
                    <?php if ($mode->isVote()) : ?>
                        <?php if ($event->factionPool !== null) : ?>
                            <p>
                                <?= t('These <strong>%s factions</strong> were drawn for the draft.', count($event->factionPool)) ?>
                                <?= $number == 1
                                    ? t('<strong>One of them gets banned</strong>, and you draft from the other %s.', count($event->factionPool) - $number)
                                    : t('<strong>%s of them get banned</strong>, and you draft from the other %s.', $number, count($event->factionPool) - $number) ?>
                            </p>
                        <?php endif; ?>
                        <p>
                            <?= t('Choose <strong>%s</strong> factions, the one you want to get rid of the most goes first.', $size) ?>
                            <?php if ($mode == \App\Event\BanMode::WEIGHTED) : ?>
                                <?= t('It gets %s points, every one after that 2 less.', 2 * $size + 1) ?>
                                <?= $number == 1 ? t('The faction with the most points is banned.') : t('The %s factions with the most points are banned.', $number) ?>
                            <?php else : ?>
                                <?= $number == 1 ? t('The first one is your ban vote.') : t('The first %s are your ban votes.', $number) ?>
                                <?= $splitTies
                                    ? t('The last %s are backups.', \App\Event\BanSettings::BACKUP_VOTES)
                                    : t('The last %s are backups, they only count if there is a tie.', \App\Event\BanSettings::BACKUP_VOTES) ?>
                            <?php endif; ?>
                        </p>
                        <?php if ($splitTies) : ?>
                            <p><?= t('If there is a tie, the tied factions are divided over the tables.') ?><?= $mode == \App\Event\BanMode::VOTE ? ' ' . t('Backups decide which table comes first.') : '' ?></p>
                        <?php elseif ($splitLastTies) : ?>
                            <p><?= $mode == \App\Event\BanMode::VOTE
                                ? t('If factions are still tied after counting the backups, they are divided over the tables.')
                                : t('If factions are still tied after counting how many players have chosen them, they are divided over the tables.') ?></p>
                        <?php endif; ?>
                        <p>
                            <?= $perTable && $multipleTables ? t('Your vote only counts for your own table.') : t('Everyone votes together.') ?>
                            <?= t('Votes are saved without your name. Others can see that you voted, but not what you voted for. You can\'t change your vote afterwards.') ?>
                        </p>
                    <?php else : ?>
                        <p>
                            <?= t('These <strong>%s factions</strong> were drawn for the draft.', count($event->factionPool ?? [])) ?>
                            <?= $number == 1
                                ? t('<strong>Everyone bans one</strong>, and you draft from what\'s left.')
                                : t('<strong>Everyone bans %s</strong>, and you draft from what\'s left.', $number) ?>
                            <?= ! $multipleTables ? '' : ($perTable ? t('Bans only count for your own table.') : t('Bans count for all tables.')) ?>
                        </p>
                        <?php if ($mode == \App\Event\BanMode::SECRET) : ?>
                            <p><?= t('Nobody sees what you ban, it\'s saved without your name. The banned factions are shown when everyone is done. If several players ban the same one, there\'s more left to draft.') ?></p>
                        <?php endif; ?>
                        <p id="ban-turn" role="status"></p>
                    <?php endif; ?>

                    <?php if (! empty($event->proposedGalacticEvents)) : ?>
                        <div class="galactic-events">
                            <h4><?= count($event->proposedGalacticEvents) > 1 ? t('Do you want to play with these galactic events?') : t('Do you want to play with this galactic event?') ?></h4>
                            <p class="help"><?= t('Drawn at random. Only used if more players accept than decline, so not if there is a tie.') ?></p>
                            <?php foreach ($event->proposedGalacticEvents as $id) : ?>
                                <?php $galacticEvent = \App\TwilightImperium\GalacticEvent::all()[$id]; ?>
                                <fieldset class="event-vote" data-id="<?= $id ?>" aria-label="<?= htmlspecialchars(t($galacticEvent->name)) ?>">
                                    <p class="event-title"><?php include 'templates/galactic-event-title.php'; ?></p>
                                    <p class="event-summary"><?= htmlspecialchars(t($galacticEvent->summary)) ?></p>
                                    <div class="answers">
                                        <label><input type="radio" name="event_<?= $id ?>" value="accept" /> <?= t('Accept') ?></label>
                                        <label><input type="radio" name="event_<?= $id ?>" value="decline" /> <?= t('Decline') ?></label>
                                    </div>
                                    <details class="event-more">
                                        <summary><?= t('What exactly does it do?') ?></summary>
                                        <?php include 'templates/galactic-event-effect.php'; ?>
                                    </details>
                                </fieldset>
                            <?php endforeach; ?>
                        </div>
                        <h4 class="voting-only"><?= t('Which factions do you want to ban?') ?></h4>
                    <?php endif; ?>

                    <div class="voting-only">
                        <ol id="ranking"></ol>
                        <p class="buttons">
                            <button type="button" id="submit-vote" disabled><?= $mode->isVote() ? t('Submit vote') : t('Ban') ?></button>
                            <?php if (! $mode->isVote()) : ?>
                                <button type="button" class="quiet" id="pass-vote"><?= t('Ban nobody') ?></button>
                            <?php endif; ?>
                        </p>
                    </div>

                    <div id="ballot-factions">
                        <?php foreach ($event->votableFactions() as $faction) : ?>
                            <button type="button" class="ballot-faction" aria-pressed="false" data-faction="<?= htmlspecialchars($faction->name) ?>">
                                <span class="rank"></span>
                                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" />
                                <span class="name"><?= htmlspecialchars(t($faction->name)) ?> <small class="banned-by"></small></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                    <p class="help"><?= t('Not sure about a faction? Everything about each one is in the %srules overview%s, under "Factions".', '<a target="_blank" rel="noopener" href="' . url('rules') . '">', '</a>') ?></p>
                </div>
            <?php endif; ?>

            <div id="event-session" class="card">
                <h3><?= t('Passkey') ?></h3>
                <p id="my-passkeys"></p>
                <form id="restore-form">
                    <p><?= t('Switching to another device? Enter your passkey there to continue.') ?></p>
                    <div class="inline-form">
                        <input type="text" name="secret" placeholder="<?= t('Passkey') ?>" aria-label="<?= t('Passkey') ?>" autocomplete="off" />
                        <button type="submit"><?= t('Continue') ?></button>
                    </div>
                </form>
            </div>
        </div>
    </main>

    <?php include 'templates/claim-popup.php'; ?>

    <div class="popup" id="error-popup">
        <div class="content">
            <p id="error-message"></p>
            <div class="buttons"><button type="button" id="close-error"><?= t('Ok') ?></button></div>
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
