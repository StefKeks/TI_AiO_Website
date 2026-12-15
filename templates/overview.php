<?php
    /** @var \App\Event\Event $event */
    /** @var array $overview */
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Overview: <?= $event->settings->name ?> | TI4 - Milty Draft</title>
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/event.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:ital,wght@0,300;0,600;1,300&family=Staatliches&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
</head>

<body>
    <div class="container" id="overview">
        <h1><?= $event->settings->name ?></h1>
        <h2>Overview of all tables</h2>

        <div class="content-wrap">
            <p class="page-tools">
                <a class="btn small" href="<?= url('e/' . $event->id) ?>">Find your table</a>
                <button type="button" class="small show-qr" data-link="e/<?= $event->id ?>">Show QR code</button>
            </p>
            <div id="overview-tables"></div>
        </div>
    </div>

    <script>
        window.overview_data = <?= json_encode($overview, JSON_HEX_TAG) ?>;
        window.routes = {
            "data": "<?= url('api/event/' . $event->id . '/overview') ?>",
            "draft": "<?= url('d/') ?>",
            "faction_images": "<?= url('img/factions/ti_') ?>"
        };
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/overview.js') ?>"></script>
</body>
</html>
