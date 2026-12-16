<?php
    /** @var ?string $error */
    $page = 'error';
    $title = 'Something went wrong | TI4 - Milty Draft';
    $heading = 'Milty Draft';
    $subtitle = 'Whoops';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container">
        <div class="content-wrap">
            <div class="card reading">
                <h2><?= $error ?? 'Something went wrong' ?></h2>
                <p>If this was a draft, it might have been deleted, or a part of the link is missing.</p>
                <div class="buttons">
                    <a class="btn" href="<?= url('stats') ?>">Find my drafts</a>
                    <a class="btn quiet" href="<?= url('') ?>">New draft</a>
                </div>
            </div>
        </div>
    </main>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
</body>

</html>