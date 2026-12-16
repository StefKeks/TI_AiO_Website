<?php
    /** @var \App\Draft\Draft $draft */
    /** @var array<\App\Draft\Player> $players in the order of their seats, empty if the draft isn't done */
    /** @var \App\TwilightImperium\Components $components */
    $showItems = function (array $items): void {
        foreach ($items as $item) : ?>
            <label class="item">
                <input type="checkbox" data-name="<?= htmlspecialchars($item['name'] . '|' . $item['details']) ?>" />
                <span class="count"><?= $item['count'] ?? '' ?></span>
                <span class="name"><?= htmlspecialchars($item['name']) ?><?php if ($item['details'] != '') : ?> <small><?= htmlspecialchars($item['details']) ?></small><?php endif; ?></span>
            </label>
        <?php endforeach;
    };

    $page = 'components';
    $title = 'Checklist: ' . $draft->settings->name . ' | TI4 - Milty Draft';
    $styles = ['components'];
    $heading = $draft->settings->name;
    $subtitle = 'Component checklist';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="components">
        <div class="content-wrap">
            <div class="page-tools">
                <button type="button" class="small show-qr"><?= \App\Http\Navigation::icon('qr') ?> QR code</button>
                <?php if ($draft->isDone) : ?>
                    <button type="button" class="small" id="print">Print</button>
                    <button type="button" class="small" id="uncheck-all">Uncheck everything</button>
                <?php endif; ?>
            </div>

            <?php if (! $draft->isDone) : ?>
                <p>The list is ready as soon as the <a href="<?= url('d/' . $draft->id) ?>">draft</a> is done.</p>
            <?php else : ?>
                <p class="no-print">Tick what you have. Only this device remembers the ticks, so everyone can use their own list. After the game, uncheck everything and use it again to pack up.</p>
                <p class="no-print"><label class="check" for="only-missing"><input type="checkbox" id="only-missing" /> Only show what's missing</label></p>

                <?php foreach ($players as $player) :
                    $faction = (string) $player->pickedFaction;
                    $start = $components->atTheStart($faction); ?>
                    <details class="player-list" data-player="<?= $player->id->value ?>" open>
                        <summary>
                            <strong><?= htmlspecialchars($player->name) ?></strong>
                            <span class="faction-name"><?= htmlspecialchars($faction) ?></span>
                            <span class="progress"></span>
                        </summary>
                        <div class="groups">
                            <section class="group" data-group="faction">
                                <h3>Faction <span class="progress"></span></h3>
                                <p class="group-help">Everything with the symbol of <?= htmlspecialchars($faction) ?></p>
                                <?php $showItems($components->ofFaction($faction, $draft->homeOfKeleres())); ?>
                            </section>
                            <section class="group" data-group="color">
                                <h3>Color <span class="progress"></span></h3>
                                <p class="group-help">
                                    <label>Everything in this color:
                                        <select class="color">
                                            <option value="">Choose a color</option>
                                            <?php foreach ($components->colors() as $color) : ?><option><?= $color ?></option><?php endforeach; ?>
                                        </select>
                                    </label>
                                </p>
                                <?php $showItems($components->ofColor()); ?>
                                <h4>Plastic units</h4>
                                <div class="units"><?php $showItems($components->units()); ?></div>
                            </section>
                            <?php if ($start != []) : ?>
                                <section class="group" data-group="start">
                                    <h3>Ready to start <span class="progress"></span></h3>
                                    <p class="group-help">What you put on the table before the first round</p>
                                    <?php $showItems($start); ?>
                                </section>
                            <?php endif; ?>
                        </div>
                    </details>
                <?php endforeach; ?>

                <?php if ($components->thundersEdge) : ?>
                    <p>With Thunder's Edge you can also use the command and control tokens in your color, instead of the ones of your faction.</p>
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