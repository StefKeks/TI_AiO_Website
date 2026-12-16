<?php
    use App\TwilightImperium\Edition;
    use App\TwilightImperium\GalacticEvent;

    $prefillNames = get('debug', false) == true ? ['Amy', 'Ben', 'Charlie', 'Desmond', 'Esther', 'Frank'] : [];
    $withDiscordantStars = ! Edition::DISCORDANT_STARS->isArchived();

    $page = 'setup';
    $title = 'TI4 - Milty Draft';
    $styles = ['setup', 'rules'];
    $heading = 'Milty Draft';
    $subtitle = 'for Twilight Imperium, 4th edition';
    include 'templates/head.php';
?>
<body>
<?php include 'templates/header.php'; ?>

<main class="container" id="tabs">
    <div class="tab active" id="generator">
        <form id="generate-form" action="generate.php" method="post" novalidate>
            <div class="content-wrap">
                <p class="notice" id="continue" hidden>Continue with <a href="#"></a></p>

                <section class="card">
                    <div class="card-title">
                        <h2>Who's playing?</h2>
                        <button id="use-last-setup" type="button" class="small quiet" title="Fill in the names and settings you used last time on this device">
                            Use my last setup
                        </button>
                    </div>

                    <div class="steppers">
                        <div class="stepper">
                            <label for="num_players">Players</label>
                            <button type="button" data-step="-1" aria-label="Fewer players">&minus;</button>
                            <input type="number" name="num_players" id="num_players" value="6" min="3" max="8" required />
                            <button type="button" data-step="1" aria-label="More players">+</button>
                        </div>
                        <div class="stepper">
                            <label for="num_tables">Tables</label>
                            <button type="button" data-step="-1" aria-label="Fewer tables">&minus;</button>
                            <input type="number" name="num_tables" id="num_tables" value="1" min="1" max="20" required />
                            <button type="button" data-step="1" aria-label="More tables">+</button>
                        </div>
                    </div>
                    <p class="help" id="table_help"></p>
                    <p class="error" id="even_player_number_error">Alliance mode needs an even number of players</p>

                    <div class="players_inputs">
                        <?php foreach (range(0, 3) as $team) : ?>
                            <div class="alliance_team team_<?= 'abcd'[$team] ?>">
                                <p class="team_label">Team <?= $team + 1 ?></p>
                                <?php foreach ([$team * 2, $team * 2 + 1] as $i) : ?>
                                    <div class="player">
                                        <input type="text" placeholder="Player <?= $i + 1 ?>" aria-label="Name of player <?= $i + 1 ?>" name="player[]" value="<?= $prefillNames[$i] ?? '' ?>" autocomplete="off" maxlength="60" />
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endforeach; ?>
                    </div>

                    <div class="checks">
                        <label for="choose_admins" class="check">
                            <input type="checkbox" name="choose_admins" id="choose_admins" /> Choose admins among the players
                        </label>
                        <span class="help" id="admins_help">
                            Tick at least one player per table, or <a href="#" id="all-admins">everyone</a>. Admins can pick for others, undo picks, release names and restart the game tracker, but only at their own table. If tables are randomised, every table still gets one. You can change this later.
                        </span>
                        <label for="seat_in_order" class="check multiple_tables_only">
                            <input type="checkbox" name="seat_in_order" id="seat_in_order" /> Fill the tables in this order (don't randomise)
                        </label>
                        <label for="preset_draft_order" class="check">
                            <input type="checkbox" name="preset_draft_order" id="preset_draft_order" /> Draft in this order (don't randomise)
                        </label>
                    </div>
                </section>

                <section class="card">
                    <h2>What do you play with?</h2>
                    <div class="chips" role="group" aria-label="Expansions">
                        <label for="expansion_pok" class="chip">
                            <input type="checkbox" data-toggle-expansion="PoK" id="expansion_pok" checked class="auto-enable" /> Prophecy of Kings
                        </label>
                        <label for="expansion_te" class="chip">
                            <input type="checkbox" data-toggle-expansion="TE" id="expansion_te" checked class="auto-enable" /> Thunder's Edge
                        </label>
                        <?php if ($withDiscordantStars) : ?>
                            <label for="expansion_ds" class="chip">
                                <input type="checkbox" data-toggle-expansion="DS" id="expansion_ds" class="auto-enable" /> Discordant Stars
                            </label>
                            <label for="expansion_dsplus" class="chip">
                                <input type="checkbox" data-toggle-expansion="DSPlus" id="expansion_dsplus" class="auto-enable" /> Discordant Stars Plus
                            </label>
                        <?php endif; ?>
                    </div>

                    <h3 id="amount-title">How much choice should everyone have?</h3>
                    <div class="chips amounts" role="radiogroup" aria-labelledby="amount-title">
                        <?php foreach ([
                            'recommended' => 'Recommended',
                            'more' => 'More choice',
                            'less' => 'Tight',
                            'custom' => 'My own numbers',
                        ] as $value => $label) : ?>
                            <label class="chip" for="amount_<?= $value ?>">
                                <input type="radio" name="amount" id="amount_<?= $value ?>" value="<?= $value ?>"<?= $value == 'recommended' ? ' checked' : '' ?> />
                                <span><?= $label ?> <small></small></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </section>

                <h2 class="more-title">Everything else <small>is optional</small></h2>

                <details class="card fold" id="fold-bans">
                    <summary><h3>Faction bans</h3> <span class="fold-summary"></span></summary>
                    <p>Let players vote anonymously to ban factions before the draft starts. Everyone also picks 2 backup factions, these only matter if there is a tie. Banned factions are replaced, so the number of factions in the draft stays the same.</p>
                    <div class="input">
                        <label for="num_bans">Number of factions to ban</label>
                        <input type="number" name="num_bans" id="num_bans" value="0" min="0" required />
                        <span class="help">0 skips the vote.</span>
                    </div>

                    <div class="vote_scope_options">
                        <h4>Who votes together?</h4>
                        <label class="check"><input type="radio" name="vote_scope" value="shared" checked /> All tables together</label>
                        <label class="check"><input type="radio" name="vote_scope" value="table" /> Each table separately</label>
                        <p class="help">Voting separately means that tables can end up with different bans, but each table can start as soon as its own players have voted.</p>
                    </div>

                    <div class="tie_break_options">
                        <h4>What if there's a tie?</h4>
                        <label class="check"><input type="radio" name="tie_break" value="backup" checked /> Use the backup votes</label>
                        <label class="check"><input type="radio" name="tie_break" value="split" /> Divide the tied factions over the tables</label>
                        <label class="check"><input type="radio" name="tie_break" value="both" /> Both: backup votes first, then divide what's still tied</label>
                        <p class="help">Backup votes keep the bans the same everywhere. Dividing them means that with a tie between two factions, table 1 bans one and table 2 bans the other.</p>
                        <p class="help" id="tie_break_note"><strong>Dividing factions needs more than one table, and all tables have to vote together.</strong></p>
                    </div>
                </details>

                <details class="card fold" id="fold-events">
                    <summary><h3>Galactic events</h3> <span class="fold-summary"></span></summary>
                    <p>
                        <strong>Forced</strong> events are always in play. <strong>Can be drawn</strong> means that the event might be picked at random.
                        If there is a ban vote, players also accept or decline each drawn event: it's only used if more players accept than decline.
                    </p>
                    <div class="input">
                        <label for="num_random_events">Number of events to draw</label>
                        <input type="number" name="num_random_events" id="num_random_events" value="1" min="0" max="20" required />
                        <span class="help">Nothing is drawn if you don't mark any event as "can be drawn".</span>
                    </div>
                    <p><a href="#" class="set-events" data-value="accepted">All can be drawn</a> / <a href="#" class="set-events" data-value="">Use none</a></p>
                    <p class="help">Click a name to read its effect. The number is its complexity.</p>
                    <div class="galactic-events compact">
                        <?php foreach (GalacticEvent::all() as $galacticEvent) : ?>
                            <div class="galactic-event">
                                <details>
                                    <summary><?= htmlspecialchars($galacticEvent->name) ?> <span title="Complexity">(<?= $galacticEvent->complexity ?>)</span></summary>
                                    <p><?= implode('<br />', array_map('htmlspecialchars', $galacticEvent->effect)) ?></p>
                                    <?php if ($galacticEvent->draftNote != null) : ?>
                                        <p><strong>Note:</strong> <?= htmlspecialchars($galacticEvent->draftNote) ?></p>
                                    <?php endif; ?>
                                </details>
                                <select name="galactic_events[<?= $galacticEvent->id ?>]" aria-label="<?= htmlspecialchars($galacticEvent->name) ?>">
                                    <option value="">Not used</option>
                                    <option value="accepted">Can be drawn</option>
                                    <option value="forced">Forced</option>
                                </select>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p class="help">Texts are from the <a target="_blank" rel="noopener" href="https://twilight-imperium.fandom.com/wiki/Galactic_Events">Twilight Imperium Wiki</a> (CC-BY-SA).</p>
                </details>

                <details class="card fold" id="fold-alliance">
                    <summary><h3>Alliance mode</h3> <span class="fold-summary"></span></summary>
                    <p>Play in teams of two. This variant is from Codex II, <a target="_blank" rel="noopener" href="https://twilight-imperium.fandom.com/wiki/Alliance_Game_Variant">read how it works</a>.</p>
                    <label for="alliance_toggle" class="check">
                        <input type="checkbox" name="alliance_on" id="alliance_toggle" value="1" /> Play in teams
                    </label>
                    <div class="alliance_only alliance_settings">
                        <h4>Teams</h4>
                        <label class="check"><input type="radio" name="alliance_teams" value="preset" checked /> As entered above</label>
                        <label class="check"><input type="radio" name="alliance_teams" value="random" /> Random</label>

                        <h4>Where do partners sit?</h4>
                        <label class="check"><input type="radio" name="alliance_teams_position" value="none" checked /> Anywhere</label>
                        <label class="check"><input type="radio" name="alliance_teams_position" value="neighbors" /> Next to each other</label>
                        <label class="check"><input type="radio" name="alliance_teams_position" value="opposites" /> Opposite each other</label>

                        <h4>Do partners have to pick the same category?</h4>
                        <label class="check"><input type="radio" name="force_double_picks" value="false" checked /> No</label>
                        <label class="check"><input type="radio" name="force_double_picks" value="true" /> Yes</label>
                        <p class="help">If one of them picks a faction, the other one has to pick a faction as well.</p>
                    </div>
                </details>

                <details class="card fold" id="fold-slices">
                    <summary><h3>Slices</h3> <span class="fold-summary"></span></summary>
                    <div class="inputs">
                        <div class="input">
                            <label for="num_slices">Number of slices</label>
                            <input type="number" id="num_slices" name="num_slices" value="7" min="3" max="<?= $withDiscordantStars ? 15 : 11 ?>" />
                            <span class="help">Recommended: players + 1. For 10 or more, set the maximum total to 13.</span>
                        </div>
                        <div class="input">
                            <label for="min_legendaries">Minimum number of legendary planets</label>
                            <input type="number" value="2" min="0" max="<?= $withDiscordantStars ? 12 : 7 ?>" name="min_legendaries" id="min_legendaries" />
                            <span class="help"><a target="_blank" rel="noopener" href="https://twilight-imperium.fandom.com/wiki/Planets_and_Systems#Legendary_Planets">There are</a> 2 in Prophecy of Kings and 5 in Thunder's Edge<?= $withDiscordantStars ? ', and 5 in Discordant Stars Plus' : '' ?>.</span>
                        </div>
                    </div>
                    <label for="wormholes" class="check">
                        <input type="checkbox" name="wormholes" id="wormholes" checked /> At least 2 alpha and 2 beta wormholes
                    </label>
                    <label for="max_wormhole" class="check">
                        <input type="checkbox" name="max_wormhole" id="max_wormhole" checked /> No more than 1 wormhole per slice
                    </label>

                    <h4>Optimal values</h4>
                    <details class="explanation">
                        <summary>What's an optimal value?</summary>
                        <p>You can use a planet for its resources or its influence, but not both. So only the higher value counts, and if they're equal, half of each. For example, Starpoint (3/1) counts as 3/0, Corneeq (1/2) as 0/2, and Rigel III (1/1) as ½/½.</p>
                    </details>
                    <div class="inputs">
                        <div class="input">
                            <label for="min_inf">Minimum influence</label>
                            <input type="number" id="min_inf" required min="0" step="0.5" name="min_inf" value="4" />
                        </div>
                        <div class="input">
                            <label for="min_res">Minimum resources</label>
                            <input type="number" id="min_res" required min="0" step="0.5" name="min_res" value="2.5" />
                        </div>
                        <div class="input">
                            <label for="min_total">Minimum total</label>
                            <input type="number" id="min_total" required min="0" step="0.5" name="min_total" value="9" />
                        </div>
                        <div class="input">
                            <label for="max_total">Maximum total</label>
                            <input type="number" id="max_total" required min="0" step="0.5" name="max_total" value="12" />
                        </div>
                    </div>

                    <h4>Tiles</h4>
                    <label for="tiles_base" class="check">
                        <input type="checkbox" class="draft-tiles auto-enable" name="tileSets[BaseGame]" id="tiles_base" checked disabled /> Base game
                    </label>
                    <label for="tiles_pok" class="check" data-expansion="PoK">
                        <input type="checkbox" class="draft-tiles auto-enable" name="tileSets[PoK]" id="tiles_pok" checked /> Prophecy of Kings
                    </label>
                    <label for="tiles_te" class="check" data-expansion="TE">
                        <input type="checkbox" class="draft-tiles auto-enable" name="tileSets[TE]" id="tiles_te" checked /> Thunder's Edge
                    </label>
                    <?php if ($withDiscordantStars) : ?>
                        <label for="tiles_dsplus" class="check" data-expansion="DSPlus">
                            <input type="checkbox" class="draft-tiles auto-enable" name="tileSets[DSPlus]" id="tiles_dsplus" /> Discordant Stars Plus
                        </label>
                    <?php endif; ?>

                    <div class="input">
                        <h4><label for="custom_slices">Your own slices</label></h4>
                        <textarea rows="4" name="custom_slices" id="custom_slices" placeholder="1, 2, 3, 4, 5<?= "\n" ?>6, 7, 8, 9, 10<?= "\n" ?>..."></textarea>
                        <span class="help">
                            Instead of generating slices, you can enter the tiles of each one: one slice per line, separated by commas. The order matters:<br />
                            <img class="slice-help" src="<?= url('img/slice-layout.png') ?>" alt="1: left of the home system, 2: in front of it, 3: right of it, 4: in front of 1, 5: next to Mecatol Rex" loading="lazy" />
                        </span>
                    </div>
                </details>

                <details class="card fold" id="fold-factions">
                    <summary><h3>Factions</h3> <span class="fold-summary"></span></summary>
                    <div class="input">
                        <label for="num_factions">Number of factions</label>
                        <input type="number" id="num_factions" name="num_factions" value="9" min="3" />
                        <span class="help">Recommended: players + 3. Fewer options make it more competitive.</span>
                    </div>
                    <h4>Sets</h4>
                    <label for="factions_base" class="check">
                        <input type="checkbox" class="draft-faction auto-enable" name="factionSets[BaseGame]" id="factions_base" checked /> Base game
                    </label>
                    <label for="factions_pok" class="check" data-expansion="PoK">
                        <input type="checkbox" class="draft-faction auto-enable" name="factionSets[PoK]" id="factions_pok" checked /> Prophecy of Kings
                    </label>
                    <label for="factions_keleres" class="check" data-expansion="PoK">
                        <input type="checkbox" name="include_keleres" class="draft-faction" data-num="1" data-set="keleres" id="factions_keleres" /> The Council Keleres
                    </label>
                    <span class="help">From Codex III, and included in Thunder's Edge.</span>
                    <label for="factions_te" class="check" data-expansion="TE">
                        <input type="checkbox" class="draft-faction auto-enable" name="factionSets[TE]" id="factions_te" checked /> Thunder's Edge
                    </label>
                    <?php if ($withDiscordantStars) : ?>
                        <label for="factions_ds" class="check" data-expansion="DS">
                            <input type="checkbox" class="draft-faction auto-enable" name="factionSets[DS]" id="factions_ds" /> Discordant Stars
                        </label>
                        <label for="factions_dsplus" class="check" data-expansion="DSPlus">
                            <input type="checkbox" class="draft-faction auto-enable" name="factionSets[DSPlus]" id="factions_dsplus" /> Discordant Stars Plus
                        </label>
                    <?php endif; ?>

                    <h4>Leave out single factions</h4>
                    <p class="help">Uncheck what you don't want. If there are more left than you need, the draft gets a random selection. If there aren't enough, random other ones are added.</p>
                    <p><a href="#" id="select-all">Select all</a> / <a href="#" id="deselect-all">Deselect all</a></p>
                    <div class="input-group factions">
                        <?php require_once 'templates/factions.php'; ?>
                    </div>
                </details>

                <details class="card fold" id="fold-more">
                    <summary><h3>Name, password and timer</h3> <span class="fold-summary"></span></summary>
                    <div class="inputs">
                        <div class="input">
                            <label for="game_name">Name of the game</label>
                            <input type="text" placeholder="Leave empty for a random name" maxlength="100" name="game_name" id="game_name" autocomplete="off" />
                            <span class="help">Helps you find it again. A random name is something like "Operation Glorious Drama".</span>
                        </div>
                        <div class="input">
                            <label for="admin_password">Admin password</label>
                            <input type="text" placeholder="Leave empty for a random passkey" name="admin_password" id="admin_password" autocomplete="off" />
                            <span class="help">To continue as the admin on another device. It's saved as plain text, so don't reuse a real one.</span>
                        </div>
                        <div class="input">
                            <label for="seed">Seed</label>
                            <input type="number" id="seed" name="seed" placeholder="Leave empty for random" />
                            <span class="help">With the same seed and settings you get the same draft again. It's shown in the settings of a draft.</span>
                        </div>
                    </div>
                    <label for="show_timer" class="check">
                        <input type="checkbox" name="show_timer" id="show_timer" /> Show a pick timer
                    </label>
                    <span class="help">Shows how long the current player has been thinking. Nothing happens if they take too long.</span>
                </details>

                <p class="install-hint" hidden>This site also works as an app on your phone, with its own icon and "your turn" notifications. <button type="button" class="small quiet install-app">Install it</button></p>
            </div>

            <div class="submit-bar">
                <p id="error" class="error" role="alert"></p>
                <p id="setup-summary"></p>
                <button type="submit" id="submit">Create the draft</button>
            </div>
        </form>
    </div>

    <?php require_once 'templates/rules.php'; ?>
    <?php require_once 'templates/tutorials.php'; ?>
    <?php require_once 'templates/faq.php'; ?>
</main>

<?php include 'templates/loading.php'; ?>

<script>
    window.routes = {
        "generate": "<?= url('api/generate') ?>",
        "draft": "<?= url('d/') ?>",
        "event": "<?= url('e/') ?>"
    }
</script>

<script src="<?= asset_url('js/vendor.js') ?>"></script>
<script src="<?= asset_url('js/nav.js') ?>"></script>
<script src="<?= asset_url('js/share.js') ?>"></script>
<script src="<?= asset_url('js/main.js') ?>"></script>
<script src="<?= asset_url('js/setup.js') ?>"></script>
<script src="<?= asset_url('js/rules.js') ?>"></script>
</body>

</html>