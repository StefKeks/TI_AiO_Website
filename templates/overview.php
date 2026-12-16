<?php
    /** @var \App\Event\Event $event */
    /** @var array $overview */

    $page = 'overview';
    $title = 'Overview: ' . $event->settings->name . ' | TI4 - Milty Draft';
    $styles = ['event'];
    $heading = $event->settings->name;
    $subtitle = 'Overview of all tables';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="overview">
        <div class="content-wrap">
            <div class="page-tools">
                <button type="button" class="small show-qr" data-link="e/<?= $event->id ?>"><?= \App\Http\Navigation::icon('qr') ?> QR code</button>
            </div>
            <div id="overview-tables"></div>
        </div>
    </main>

    <script>
        window.overview_data = <?= json_encode($overview, JSON_HEX_TAG) ?>;
        window.routes = {
            "data": "<?= url('api/event/' . $event->id . '/overview') ?>",
            "draft": "<?= url('d/') ?>",
            "faction_images": "<?= url('img/factions/ti_') ?>"
        };
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/overview.js') ?>"></script>
</body>
</html>
