<?php
    /** @var ?\App\Draft\Draft $draft */

    $page = 'rules';
    $title = t('Rules overview') . ' | TI4 - Milty Draft';
    $styles = ['rules'];
    $heading = t('Rules overview');
    $subtitle = $draft != null ? t('for %s', $draft->settings->name) : '';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="rules-page">
        <div class="content-wrap">
            <?php include 'templates/rules-overview.php'; ?>
        </div>
    </main>

    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/rules.js') ?>"></script>
</body>
</html>