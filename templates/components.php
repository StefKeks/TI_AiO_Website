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
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Components: <?= $draft->settings->name ?> | TI4 - Milty Draft</title>
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/components.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:ital,wght@0,300;0,600;1,300&family=Staatliches&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
</head>

<body>
    <div class="container" id="components">
        <h1><?= $draft->settings->name ?></h1>
        <h2>Component checklist</h2>

        <div class="content-wrap">
            <p class="page-tools">
                <a class="btn small" href="<?= url('d/' . $draft->id) ?>">Draft and map</a>
                <a class="btn small" href="<?= url('d/' . $draft->id . '/game') ?>">Game tracker</a>
                <a class="btn small" href="<?= url('rules?draft=' . $draft->id) ?>">Rules</a>
                <button type="button" class="small show-qr">Show QR code</button>
                <?php if ($draft->isDone) : ?>
                    <button type="button" class="small" id="print">Print</button>
                    <button type="button" class="small" id="uncheck-all">Uncheck everything</button>
                <?php endif; ?>
            </p>

            <?php if (! $draft->isDone) : ?>
                <p>The list is ready as soon as the <a href="<?= url('d/' . $draft->id) ?>">draft</a> is done.</p>
            <?php else : ?>
                <p class="no-print">Tick what you have. Only this device remembers the ticks, so everyone can use their own list. After the game, uncheck everything and use it again to pack up.</p>
                <p class="no-print"><label for="only-missing"><input type="checkbox" id="only-missing" /> Only show what's missing</label></p>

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
    </div>

    <script>
        window.draft_id = <?= json_encode($draft->id) ?>;
        window.routes = {"draft": "<?= url('d/') ?>"};
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/components.js') ?>"></script>
</body>
</html>