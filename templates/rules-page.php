<?php
    /** @var ?\App\Draft\Draft $draft */
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Rules overview | TI4 - Milty Draft</title>
    <link rel="stylesheet" href="<?= asset_url('css/style.css') ?>">
    <link rel="stylesheet" href="<?= asset_url('css/rules.css') ?>">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Source+Sans+Pro:ital,wght@0,300;0,600;1,300&family=Staatliches&display=swap" rel="stylesheet">
    <link rel="icon" type="image/png" sizes="32x32" href="/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="/favicon-16x16.png">
</head>

<body>
    <div class="container" id="rules-page">
        <h1>Rules overview</h1>

        <div class="content-wrap">
            <p class="page-tools">
                <?php if ($draft != null) : ?>
                    <a class="btn small" href="<?= url('d/' . $draft->id) ?>">Draft and map</a>
                    <a class="btn small" href="<?= url('d/' . $draft->id . '/game') ?>">Game tracker</a>
                <?php else : ?>
                    <a class="btn small" href="<?= url('') ?>">New draft</a>
                <?php endif; ?>
            </p>
            <?php include 'templates/rules-overview.php'; ?>
        </div>
    </div>

    <script src="<?= asset_url('js/rules.js') ?>"></script>
</body>
</html>