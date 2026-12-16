<?php
    /**
     * Title and navigation of every page.
     *
     * @var string $page see Navigation::items()
     * @var string $heading has to be safe to use in html
     * @var ?string $subtitle
     * @var ?\App\Draft\Draft $draft
     * @var ?\App\Event\Event $event
     */
    use App\Http\Navigation;

    $navigation = Navigation::items($page, $draft ?? null, $event ?? null);
    $showLink = function (string $id, array $item, string $extraClass = ''): void {
        $classes = trim('nav-' . $id . ($item['active'] ? ' active' : '') . ($item['hidden'] ? ' gone' : '') . ' ' . $extraClass); ?>
        <a class="<?= $classes ?>" href="<?= $item['href'] ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>><?= Navigation::icon($id) ?><span><?= $item['label'] ?></span></a>
    <?php };
?>
<header class="app-header">
    <a class="home" href="<?= url('') ?>" title="Start page"><img src="<?= asset_url('android-chrome-192x192.png') ?>" alt="Start page" width="32" height="32"></a>
    <div class="app-title">
        <h1><?= $heading ?></h1>
        <p id="subtitle"><?= $subtitle ?? '' ?></p>
    </div>
    <nav id="nav" aria-label="Pages">
        <?php foreach ($navigation as $id => $item) : ?>
            <?php if ($item['place'] != Navigation::MENU) $showLink($id, $item, $item['place'] == Navigation::WIDE ? 'wide-only' : ''); ?>
        <?php endforeach; ?>
        <button type="button" id="nav-more" aria-expanded="false" aria-controls="nav-menu"><?= Navigation::icon('more') ?><span>More</span></button>
        <div id="nav-menu" hidden>
            <?php foreach ($navigation as $id => $item) : ?>
                <?php if ($item['place'] != Navigation::BAR) $showLink($id, $item, $item['place'] == Navigation::WIDE ? 'narrow-only' : ''); ?>
            <?php endforeach; ?>
            <button type="button" id="install-app" hidden><?= Navigation::icon('install') ?><span>Install as an app</span></button>
        </div>
    </nav>
</header>