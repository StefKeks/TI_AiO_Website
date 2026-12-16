<?php
    /** @var \App\Draft\Draft $draft */
    /** @var array<\App\Draft\Player> $players in the order of their seats, empty if the draft isn't done */
    /** @var \App\TwilightImperium\Components $components */
    // the ticks are saved with the English names, so they stay when someone changes the language
    $showItems = function (array $items): void {
        foreach ($items as $item) : ?>
            <label class="item">
                <input type="checkbox" data-name="<?= htmlspecialchars($item['name'] . '|' . $item['details']) ?>" />
                <span class="count"><?= $item['count'] ?? '' ?></span>
                <span class="name"><?= htmlspecialchars(t($item['name'])) ?><?php if ($item['details'] != '') : ?> <small><?= htmlspecialchars(t_list($item['details'])) ?></small><?php endif; ?></span>
            </label>
        <?php endforeach;
    };

    $page = 'components';
    $title = t('Checklist: %s', $draft->settings->name) . ' | TI4 - Milty Draft';
    $styles = ['components'];
    $heading = $draft->settings->name;
    $subtitle = t('Component checklist');
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="components">
        <div class="content-wrap">
            <div class="page-tools">
                <button type="button" class="small show-qr"><?= \App\Http\Navigation::icon('qr') ?> <?= t('QR code') ?></button>
                <?php if ($draft->isDone) : ?>
                    <button type="button" class="small" id="print"><?= t('Print') ?></button>
                    <button type="button" class="small" id="uncheck-all"><?= t('Uncheck everything') ?></button>
                <?php endif; ?>
            </div>

            <?php if (! $draft->isDone) : ?>
                <p><?= t('The list is ready as soon as the <a href="%s">draft</a> is done.', url('d/' . $draft->id)) ?></p>
            <?php else : ?>
                <p class="no-print"><?= t('Tick what you have. Only this device remembers the ticks, so everyone can use their own list. After the game, uncheck everything and use it again to pack up.') ?></p>
                <p class="no-print"><label class="check" for="only-missing"><input type="checkbox" id="only-missing" /> <?= t('Only show what\'s missing') ?></label></p>

                <?php foreach ($players as $player) :
                    $faction = (string) $player->pickedFaction;
                    $start = $components->atTheStart($faction); ?>
                    <details class="player-list" data-player="<?= $player->id->value ?>" open>
                        <summary>
                            <strong><?= htmlspecialchars($player->name) ?></strong>
                            <span class="faction-name"><?= htmlspecialchars(t($faction)) ?></span>
                            <span class="progress"></span>
                        </summary>
                        <div class="groups">
                            <section class="group" data-group="faction">
                                <h3><?= t('Faction') ?> <span class="progress"></span></h3>
                                <p class="group-help"><?= htmlspecialchars(t('Everything with the symbol of %s', t($faction))) ?></p>
                                <?php $showItems($components->ofFaction($faction, $draft->homeOfKeleres())); ?>
                            </section>
                            <section class="group" data-group="color">
                                <h3><?= t('Color') ?> <span class="progress"></span></h3>
                                <p class="group-help">
                                    <label><?= t('Everything in this color:') ?>
                                        <select class="color">
                                            <option value=""><?= t('Choose a color') ?></option>
                                            <?php foreach ($components->colors() as $color) : ?><option value="<?= $color ?>"><?= t($color) ?></option><?php endforeach; ?>
                                        </select>
                                    </label>
                                </p>
                                <?php $showItems($components->ofColor()); ?>
                                <h4><?= t('Plastic units') ?></h4>
                                <div class="units"><?php $showItems($components->units()); ?></div>
                            </section>
                            <?php if ($start != []) : ?>
                                <section class="group" data-group="start">
                                    <h3><?= t('Ready to start') ?> <span class="progress"></span></h3>
                                    <p class="group-help"><?= t('What you put on the table before the first round') ?></p>
                                    <?php $showItems($start); ?>
                                </section>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>

                <?php if ($components->thundersEdge) : ?>
                    <p><?= t('With Thunder\'s Edge you can also use the command and control tokens in your color, instead of the ones of your faction.') ?></p>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </main>

    <script>
        window.draft_id = <?= json_encode($draft->id) ?>;
        window.routes = {"draft": "<?= url('d/') ?>"};
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/components.js') ?>"></script>
</body>
</html>