<?php
    /** @var \App\Stats\Statistics $stats */
    $percent = fn (float $share) => round($share * 100) . '%';

    $page = 'history';
    $title = 'History and statistics | TI4 - Milty Draft';
    $heading = 'History';
    $subtitle = 'and statistics';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>
    <main class="container" id="stats">
        <div class="content-wrap">
            <section class="card">
                <h2>Your drafts</h2>
                <p>Drafts you have opened on this device. Nobody else can see this list.</p>
                <ul id="history"></ul>
            </section>

            <section class="card">
            <?php if ($stats->numberOfDrafts() == 0) : ?>
                <h2>Statistics</h2>
                <p>No completed drafts yet. Once there are, you can see here which factions and slices are the most popular.</p>
            <?php else : ?>
                <h2>Most popular factions</h2>
                <p>
                    Based on <strong><?= $stats->numberOfDrafts() ?></strong> completed draft<?= $stats->numberOfDrafts() == 1 ? '' : 's' ?>,
                    <?= $stats->numberOfDraftsWithBans() ?> of them with bans. Every table counts as a draft.
                    <?php if ($stats->numberOfDrafts() < 20) : ?>
                        That's not a lot yet, so don't read too much into this.
                    <?php endif; ?>
                </p>
                <div class="table-wrap">
                    <table>
                        <tr>
                            <th>Faction</th>
                            <th title="How often this faction was picked when it was available">Picked</th>
                            <th title="1 means that it was always the first faction to go">Average order</th>
                            <th title="How often this was the first faction to be picked">Picked first</th>
                            <th>Banned</th>
                        </tr>
                        <?php foreach ($stats->factions() as $name => $faction) : ?>
                            <tr>
                                <td><?= htmlspecialchars($name) ?></td>
                                <td>
                                    <?php if ($faction['available'] > 0) : ?>
                                        <?= $percent($faction['picked'] / $faction['available']) ?>
                                        <small>(<?= $faction['picked'] ?> of <?= $faction['available'] ?>)</small>
                                    <?php else : ?>
                                        -
                                    <?php endif; ?>
                                </td>
                                <td><?= $faction['order'] !== null ? number_format($faction['order'], 1) : '-' ?></td>
                                <td><?= $faction['first'] ?: '-' ?></td>
                                <td><?= $faction['banned'] ?: '-' ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            </section>
            <section class="card">
                <h2>What makes a slice popular</h2>
                <p>The average slice that was picked first, second, and so on. If legendary planets or tech specialties are mostly at the top, your group values them highly.</p>
                <div class="table-wrap">
                    <table>
                        <tr>
                            <th>Picked</th>
                            <th>Optimal total</th>
                            <th>Resources</th>
                            <th>Influence</th>
                            <th>Legendary planets</th>
                            <th>Tech specialties</th>
                            <th>Wormholes</th>
                        </tr>
                        <?php foreach ($stats->slices() as $order => $slice) : ?>
                            <tr>
                                <td><?= $order == 0 ? 'Never picked' : ordinal($order) ?></td>
                                <td><?= number_format($slice['resources'] + $slice['influence'], 1) ?></td>
                                <?php foreach (['resources', 'influence', 'legendaries', 'specialties', 'wormholes'] as $key) : ?>
                                    <td><?= number_format($slice[$key], 1) ?></td>
                                <?php endforeach; ?>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>

            </section>
            <section class="card">
                <h2>What players pick first</h2>
                <p>
                    <?php foreach ($stats->firstPicks() as $category => $share) : ?>
                        <?= ucfirst($category) ?>: <strong><?= $percent($share) ?></strong><br />
                    <?php endforeach; ?>
                </p>

            </section>
            <section class="card">
                <h2>Positions</h2>
                <p>When each position goes, compared to the other positions.</p>
                <div class="table-wrap">
                    <table>
                        <tr><th>Position</th><th>Average order</th></tr>
                        <?php foreach ($stats->positions() as $position => $order) : ?>
                            <tr>
                                <td><?= $position == 0 ? 'Speaker' : ordinal($position + 1) ?></td>
                                <td><?= number_format($order, 1) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </table>
                </div>
            <?php endif; ?>
            </section>
        </div>
    </main>

    <script>
        window.routes = {"draft": "<?= url('d/') ?>", "event": "<?= url('e/') ?>"};
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script>$(document).ready(render_history);</script>
</body>
</html>
