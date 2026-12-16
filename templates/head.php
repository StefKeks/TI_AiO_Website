<?php
    /**
     * Start of every page.
     *
     * @var string $title
     * @var ?array<string> $styles names of extra css files
     */
?>
<!DOCTYPE html>
<html lang="<?= \App\Http\Language::current() ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, viewport-fit=cover">
    <title><?= $title ?></title>
    <link rel="preload" href="<?= url('fonts/source-sans-3-latin.woff2') ?>" as="font" type="font/woff2" crossorigin>
<?php foreach (['style', ...($styles ?? [])] as $style) : ?>
    <link rel="stylesheet" href="<?= asset_url('css/' . $style . '.css') ?>">
<?php endforeach; ?>

    <meta property="og:image" content="<?= asset_url('og.png') ?>" />
    <link rel="manifest" href="<?= asset_url('site.webmanifest') ?>">
    <link rel="apple-touch-icon" sizes="180x180" href="<?= asset_url('apple-touch-icon.png') ?>">
    <link rel="icon" type="image/png" sizes="32x32" href="<?= asset_url('favicon-32x32.png') ?>">
    <link rel="icon" type="image/png" sizes="16x16" href="<?= asset_url('favicon-16x16.png') ?>">
    <meta name="theme-color" content="#0b1533">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-title" content="Milty Draft">
</head>