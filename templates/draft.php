<?php
    /** @var \App\Draft\Draft $draft */
    /** @var bool $sharesOptions whether other tables have the same slices and factions */
    use App\Http\Navigation;
    use App\TwilightImperium\FactionSheets;

    $settings = $draft->settings;

    $page = 'draft';
    $title = $settings->name . ' | TI4 - Milty Draft';
    $styles = ['rules'];
    $heading = $settings->name;
    $subtitle = 'Milty Draft';
    include 'templates/head.php';
?>
<body>
    <?php include 'templates/header.php'; ?>

    <main class="container" id="tabs">
        <div class="tab active" id="draft">
            <div class="content-wrap">
                <?php if ($draft->canRegenerate()) : ?>
                    <p class="regen-help">
                        Something not quite right? Until the first pick, you can <a class="tabnav" href="#regen">regenerate the slices, factions and player order</a>.
                    </p>
                <?php endif; ?>

                <div class="page-tools">
                    <button type="button" class="small show-qr"><?= Navigation::icon('qr') ?> QR code</button>
                    <button type="button" class="small" id="toggle-sound"><?= Navigation::icon('sound') ?> <span></span></button>
                    <button type="button" class="small" id="toggle-push" hidden><?= Navigation::icon('bell') ?> <span></span></button>
                    <button type="button" class="small" id="manage-players" aria-pressed="false"><?= Navigation::icon('admin') ?> Manage players</button>
                </div>

                <?php if (! empty($draft->bannedFactions)) : ?>
                    <p>Banned factions: <strong><?= htmlspecialchars(implode(', ', $draft->bannedFactions)) ?></strong></p>
                <?php endif; ?>

                <div id="keleres-choice" style="display: none">
                    <h3>Home system of the Council Keleres</h3>
                    <p id="keleres-help"></p>
                    <p id="keleres-options"></p>
                </div>

                <div class="players">
                    <?php foreach (array_values($draft->players) as $i => $player) : ?>
                        <div id="player-<?= $player->id ?>" class="player">
                            <div class="player-icon" data-order="<?= $i + 1 ?>"><?= $i + 1 ?></div>
                            <div>
                                <div class="player-name">
                                    <h3><?= htmlspecialchars($player->name) ?></h3>
                                    <?= $player->team ? '<span class="team team_' . $player->team . '">Team ' . $player->team . '</span>' : '' ?>
                                    <span class="you" data-id="<?= $player->id ?>">You</span>
                                    <span class="table-admin" data-id="<?= $player->id ?>" title="Can pick for others, undo picks and release names at this table">Admin</span>
                                </div>
                                <p class="picks">
                                    <span class="pick empty chosen-faction"></span>
                                    <span class="pick empty chosen-slice"></span>
                                    <span class="pick empty chosen-position"></span>
                                    <span class="keleres-home"></span>
                                </p>
                            </div>
                            <div class="player-buttons">
                                <button type="button" class="small claim" data-id="<?= $player->id ?>">Claim</button>
                                <button type="button" class="small quiet unclaim" data-id="<?= $player->id ?>">Release</button>
                                <button type="button" class="small quiet toggle-admin" data-id="<?= $player->id ?>" title="Admins can pick for others, undo picks and release names at this table"></button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <?php include 'templates/galactic-events.php'; ?>

                <section class="factions draft-options" id="pick-faction">
                    <h3>Factions</h3>
                    <div class="options">
                        <?php foreach ($draft->factionPool as $faction) : ?>
                            <div class="faction option" data-homesystem="<?= $faction->homesystem() ?>" data-faction="<?= $faction->name ?>">
                                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" />
                                <div>
                                    <div class="faction-name"><?= $faction->name ?></div>
                                    <div class="links">
                                        <?php if (isset(FactionSheets::all()[$faction->name])) : ?>
                                            <a href="#rules" class="open-sheet" data-faction="<?= htmlspecialchars($faction->name) ?>">Details</a>
                                        <?php endif; ?>
                                        <a href="<?= url('img/reference/r_' . $faction->id . '.jpg') ?>" data-id="<?= $faction->id ?>" class="open-reference">Reference</a>
                                        <a target="_blank" rel="noopener" href="<?= $faction->linkToWiki ?>" class="more">Wiki</a>
                                        <?php if ($faction->guideUrl() != null) : ?>
                                            <a target="_blank" rel="noopener" href="<?= htmlspecialchars($faction->guideUrl()) ?>" class="more">Video guide</a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <button type="button" class="draft" data-category="faction" data-value="<?= $faction->name ?>">Draft</button>
                                <span class="drafted-by" data-category="faction" data-value="<?= $faction->name ?>"></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="slices draft-options" id="pick-slice">
                    <h3>Slices</h3>
                    <div class="options">
                        <?php foreach ($draft->slicePool as $sliceId => $slice) : ?>
                            <div class="slice option" data-slice="<?= $sliceId ?>">
                                <button type="button" class="slice-graph" aria-label="Show slice <?= $sliceId + 1 ?> larger">
                                    <span class="wrap">
                                        <?php foreach ($slice->tiles as $i => $tile) : ?>
                                            <img class="tile-<?= $i ?>" src="<?= url('img/tiles/ST_' . $tile->id . '.png') ?>" alt="Tile <?= $tile->id ?>" />
                                        <?php endforeach; ?>
                                        <img class="tile-h" src="<?= url('img/tiles/ST_0.png') ?>" alt="Home system" />
                                    </span>
                                </button>

                                <div class="slice-info">
                                    <div class="slice-title">
                                        <h4>Slice <?= $sliceId + 1 ?></h4>
                                        <div class="info">
                                            <?php foreach ($slice->specialties as $s) : ?>
                                                <img class="tech-specialty" title="<?= $s->value ?>" src="<?= url('img/tech/' . $s->value . '.webp') ?>" alt="<?= $s->value ?>" />
                                            <?php endforeach; ?>
                                            <?php foreach ($slice->legendaryPlanets as $l) : ?>
                                                <abbr class="legendary" title="<?= $l ?>"><img src="<?= url('img/legendary.webp') ?>" alt="Legendary planet"></abbr>
                                            <?php endforeach; ?>
                                            <?php foreach ($slice->wormholes as $w) : ?>
                                                <abbr class="wormhole" title="<?= $w->name ?>"><?= $w->symbol() ?></abbr>
                                            <?php endforeach; ?>
                                        </div>
                                    </div>

                                    <dl class="values">
                                        <dt>Total</dt>
                                        <dd title="Resources" class="resources"><?= $slice->totalResources ?></dd>
                                        <dd title="Influence" class="influence"><?= $slice->totalInfluence ?></dd>
                                        <dt>Optimal</dt>
                                        <dd title="Resources" class="resources"><?= $slice->optimalResources ?></dd>
                                        <dd title="Influence" class="influence"><?= $slice->optimalInfluence ?></dd>
                                    </dl>

                                    <button type="button" class="draft" data-category="slice" data-value="<?= $sliceId ?>">Draft</button>
                                </div>
                                <span class="drafted-by" data-category="slice" data-value="<?= $sliceId ?>"></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </section>

                <section class="positions draft-options" id="pick-position">
                    <h3>Positions</h3>
                    <div class="options">
                        <?php for ($i = 0; $i < count($draft->players); $i++) : ?>
                            <div class="position option" data-position="<?= $i ?>">
                                <span class="position-name"><?= $i == 0 ? 'Speaker' : ordinal($i + 1) ?></span>
                                <button type="button" class="draft" data-category="position" data-value="<?= $i ?>">Draft</button>
                                <span class="drafted-by" data-category="position" data-value="<?= $i ?>"></span>
                            </div>
                        <?php endfor; ?>
                    </div>
                </section>
            </div>

            <div class="bottom-bar" id="turn">
                <div class="turn-line">
                    <p class="turn-text" role="status">It's <strong id="current-name">x's</strong> turn to pick. <span id="admin-msg">You're an admin, so you can do this for them.</span></p>
                    <span id="turn-timer" title="Time since the last pick"></span>
                    <div class="jump">
                        <?php foreach (['faction' => 'Factions', 'slice' => 'Slices', 'position' => 'Positions'] as $category => $label) : ?>
                            <button type="button" class="btn small" data-jump="<?= $category ?>"><?= $label ?></button>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="bottom-bar" id="done">
                <div class="turn-line">
                    <p class="turn-text">The draft is done!</p>
                    <div class="jump">
                        <a class="btn view-map" href="#map">Map</a>
                        <a class="btn" href="<?= url('d/' . $draft->id . '/components') ?>">Checklist</a>
                        <a class="btn main" id="open-game" href="<?= url('d/' . $draft->id . '/game') ?>">Start the game</a>
                    </div>
                </div>
            </div>

            <script>
                window.draft = <?= json_encode($draft->toArray(false), JSON_HEX_TAG); ?>;
                window.push_key = <?= json_encode(\App\Push\PushKeys::publicKey()) ?>;
                window.shares_options = <?= json_encode($sharesOptions) ?>;
            </script>
        </div>

        <div class="tab" id="regen">
            <div class="content-wrap">
                <?php if ($draft->canRegenerate()) : ?>
                    <div class="card reading">
                        <h2>Regenerate</h2>
                        <?php if ($draft->eventId != null) : ?>
                            <p>New slices and factions apply to all tables of this event, so this is only possible until one of them starts drafting. A new player order only applies to this table.</p>
                        <?php endif; ?>
                        <p id="only-order-help">You're an admin of this table, so you can only change the player order. The organiser can change slices and factions.</p>
                        <div id="regen-options">
                            <label class="check" for="shuffle_slices"><input type="checkbox" checked id="shuffle_slices" name="shuffle_slices" /> New slices</label>
                            <label class="check" for="shuffle_factions"><input type="checkbox" checked id="shuffle_factions" name="shuffle_factions" /> New factions</label>
                            <label class="check" for="shuffle_order"><input type="checkbox" id="shuffle_order" name="shuffle_order" /> New <?= ($settings->allianceTeamMode == \App\TwilightImperium\AllianceTeamMode::RANDOM) ? 'teams and ' : '' ?>player order</label>
                            <div class="buttons"><button type="button" id="regenerate">Regenerate</button></div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <div class="tab" id="config">
            <div class="content-wrap">
                <div class="card">
                    <h2>Settings used</h2>
                    <?php
                        $lines = fn (array $values) => implode('<br />', array_map(fn ($value) => htmlspecialchars((string) $value), $values));
                        $general = [
                            'Number of players' => count($draft->players),
                            'Players draft in the order they were entered' => yesno($settings->presetDraftOrder),
                            'Number of slices' => $settings->numberOfSlices,
                            'Number of factions' => $settings->numberOfFactions,
                            'Faction sets' => $lines($settings->factionSetNames()),
                            'Tile sets' => $lines($settings->tileSetNames()),
                            'Council Keleres' => yesno($settings->includeCouncilKeleresFaction),
                            'At least 2 alpha and 2 beta wormholes' => yesno($settings->minimumTwoAlphaAndBetaWormholes),
                            'Max. 1 wormhole per slice' => yesno($settings->maxOneWormholesPerSlice),
                            'Minimum number of legendary planets' => $settings->minimumLegendaryPlanets,
                            'Minimum optimal influence' => $settings->minimumOptimalInfluence,
                            'Minimum optimal resources' => $settings->minimumOptimalResources,
                            'Minimum optimal total' => $settings->minimumOptimalTotal,
                            'Maximum optimal total' => $settings->maximumOptimalTotal,
                            'Seed' => $settings->seed->getValue(),
                        ];
                        $alliance = $settings->allianceMode ? [
                            'Teams' => ucfirst($settings->allianceTeamMode->value),
                            'Where partners sit' => ucfirst($settings->allianceTeamPosition->value),
                            'Partners pick the same category' => yesno($settings->allianceForceDoublePicks),
                        ] : [];
                        $choices = [
                            'Selected factions' => $settings->customFactions != null ? htmlspecialchars(implode(', ', $settings->customFactions)) : 'all',
                            'Own slices' => $settings->customSlices != null ? $lines(array_map(fn (array $slice) => implode(', ', $slice), $settings->customSlices)) : 'no',
                            'Slices in this draft' => $lines(array_map(fn ($slice) => implode(', ', $slice->tileIds()), $draft->slicePool)),
                        ];
                    ?>
                    <div class="settings-list">
                        <?php foreach ($general + $alliance + $choices as $label => $value) : ?>
                            <p><span><?= $label ?></span> <strong><?= $value ?></strong></p>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="tab" id="map">
            <div class="content-wrap">
                <div class="map-tools">
                    <label for="change-mapview">Show</label>
                    <select id="change-mapview">
                        <option value="hyperlane">The whole map</option>
                        <option value="slices">Single slices</option>
                    </select>
                    <button type="button" title="Rotate counter-clockwise" aria-label="Rotate counter-clockwise" class="quiet rotate-map-left">&#x27F2;</button>
                    <button type="button" title="Rotate clockwise" aria-label="Rotate clockwise" class="quiet rotate-map-right">&#x27F3;</button>
                    <button type="button" class="quiet print-button" onClick="window.print()">Print</button>
                </div>

                <div class="mapview current" id="mapview-hyperlane">
                    <div class="map-container">
                        <div class="map-offset">
                            <div id="map-wrap" class="map"></div>
                        </div>
                    </div>
                </div>

                <div class="mapview" id="mapview-slices">
                    <p>Slices are shown in speaker order.</p>
                    <div id="mapslices-wrap"></div>
                </div>

                <h3>Tiles</h3>
                <p id="tile-gather"></p>
                <h3 class="tts-map-string-title">Map string for Tabletop Simulator</h3>
                <p id="tts-string"></p>
                <span class="help">This hasn't been tested much, so some maps might give odd results.</span>
            </div>
        </div>

        <div class="tab" id="log">
            <div class="content-wrap">
                <div class="card reading">
                    <h2>Log</h2>
                    <div id="log-content"></div>
                    <br />
                    <button type="button" class="undo-last-action">Undo the last pick</button>
                </div>
            </div>
        </div>

        <div class="tab" id="session">
            <div class="content-wrap">
                <div class="card reading" id="current-session">
                    <h2>Your passkey</h2>
                    <p>Save it somewhere. You need it to continue on another device, or if this browser forgets who you are.</p>
                    <p id="current-session-admin">Admin: <strong class="passkey"></strong></p>
                    <p id="current-session-player">Player: <strong class="passkey"></strong></p>
                </div>
                <div class="card reading">
                    <h2>Continue on this device</h2>
                    <form id="secret-form" action="restore.php" method="post">
                        <p>Enter the passkey from your other device. If you've set a password, you can also use "Log in" next to your name.</p>
                        <div class="inline-form">
                            <input type="text" placeholder="Passkey" aria-label="Passkey" name="secret" autocomplete="off" />
                            <button type="submit" id="submit">Continue</button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        <?php require_once 'templates/rules.php'; ?>
        <?php require_once 'templates/tutorials.php'; ?>
        <?php require_once 'templates/faq.php'; ?>
    </main>

    <div class="popup" id="confirm-popup">
        <div class="content">
            <p>Pick <span id="confirm-category"></span> <strong id="confirm-value"></strong>?</p>
            <p id="confirm-for">It's not your turn: you're doing this for <strong></strong>.</p>
            <p class="help">Only an admin can undo this.</p>
            <div class="buttons">
                <button type="button" id="confirm">Confirm</button>
                <button type="button" class="quiet" id="confirm-cancel">Cancel</button>
            </div>
        </div>
    </div>

    <div class="popup" id="reference-popup">
        <button type="button" class="close-reference invert" aria-label="Close">&times;</button>
        <img data-base="<?= url('img/reference/r_') ?>" src="" alt="Reference card" />
    </div>
    <div class="popup" id="slice-popup"></div>

    <?php include 'templates/claim-popup.php'; ?>

    <div class="popup" id="error-popup">
        <div class="content">
            <h2>That didn't work</h2>
            <p id="error-message"></p>
            <p class="help">If this page has been open for a long time, reload it and try again.</p>
            <div class="buttons"><button type="button" id="close-error">Ok</button></div>
        </div>
    </div>

    <?php include 'templates/loading.php'; ?>

    <div class="popup" id="session-popup">
        <div class="content">
            <p id="admin">Your admin passkey is <strong class="passkey" id="popup-admin-passkey"></strong></p>
            <p id="user">Your passkey is <strong class="passkey" id="popup-passkey"></strong></p>
            <p>Write this down somewhere: you need it to continue on another device. You can always find it under "Session".</p>
            <div class="buttons"><button type="button" class="close-popup">Ok</button></div>
        </div>
    </div>

    <script>
        window.routes = {
            "claim": "<?= url('api/claim') ?>",
            "pick": "<?= url('api/pick') ?>",
            "regenerate": "<?= url('api/regenerate') ?>",
            "tile_images": "<?= url('img/tiles') ?>",
            "data": "<?= url('api/draft/' . $draft->id) ?>",
            "table_admin": "<?= url('api/table-admin') ?>",
            "undo": "<?= url('api/undo') ?>",
            "keleres": "<?= url('api/keleres') ?>",
            "restore": "<?= url('api/restore') ?>",
            "push": "<?= url('api/push') ?>",
            "draft": "<?= url('d/') ?>"
        }
    </script>
    <script src="<?= asset_url('js/vendor.js') ?>"></script>
    <script src="<?= asset_url('js/nav.js') ?>"></script>
    <script src="<?= asset_url('js/claim.js') ?>"></script>
    <script src="<?= asset_url('js/qrcode.js') ?>"></script>
    <script src="<?= asset_url('js/share.js') ?>"></script>
    <script src="<?= asset_url('js/turn-sound.js') ?>"></script>
    <script src="<?= asset_url('js/push.js') ?>"></script>
    <script src="<?= asset_url('js/live.js') ?>"></script>
    <script src="<?= asset_url('js/draft.js') ?>"></script>
    <script src="<?= asset_url('js/generate-map.js') ?>"></script>
    <script src="<?= asset_url('js/rules.js') ?>"></script>
</body>

</html>