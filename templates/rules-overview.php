<?php
    /**
     * The rules on one page, all factions and all technologies. Used in the tab of the form and the draft, and by /rules.
     *
     * Based on TI4 Adjutant by Alexandre Coderre-Chabot (CC BY 4.0), see the credits at the bottom.
     *
     * @var ?\App\Draft\Draft $draft shows what's used in this draft, everything if there is none
     */

    use App\TwilightImperium\Components;
    use App\TwilightImperium\Edition;
    use App\TwilightImperium\Faction;
    use App\TwilightImperium\FactionSheets;
    use App\TwilightImperium\Keleres;
    use App\TwilightImperium\Technologies;

    $draft ??= null;
    $picked = $draft == null ? [] : array_values(array_filter(array_column($draft->players, 'pickedFaction')));
    $inDraft = $draft == null ? [] : ($draft->isDone ? $picked : array_column($draft->factionPool, 'name'));
    $sets = $draft == null ? null : Components::forGame($draft->settings, $inDraft);
    $show = ['pok' => $sets->prophecyOfKings ?? true, 'te' => $sets->thundersEdge ?? true];

    $badges = ['pok' => 'Prophecy of Kings', 'te' => "Thunder's Edge", 'codex' => 'Codex'];
    $badge = fn (string $set) => '<span class="set set-' . $set . '">' . $badges[$set] . '</span>';
    $newText = fn (string $codex) => $badge('codex') . ' New text since Codex ' . $codex . ", which is also in the box of Thunder's Edge.";
    $setOf = function (string $name): string {
        $edition = Faction::all()[$name]->edition ?? null;

        return $name == Keleres::NAME || $edition == Edition::PROPHECY_OF_KINGS ? 'pok' : ($edition == Edition::THUNDERS_EDGE ? 'te' : '');
    };

    $showTechnology = function (array $t) use ($newText): void {
        $set = ['TE' => 'te', 'without TE' => 'no-te'][$t['only'] ?? ''] ?? (($t['set'] ?? '') == 'PoK' ? 'pok' : ''); ?>
        <article class="technology color-<?= $t['color'] ?>"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <h5>
                <?= htmlspecialchars($t['name']) ?>
                <?php if ($t['needs'] != '') : ?>
                    <span class="needs" title="Prerequisites"><?php foreach (str_split($t['needs']) as $letter) : ?><i class="dot <?= Technologies::PREREQUISITES[$letter] ?>"><?= $letter ?></i><?php endforeach; ?></span>
                <?php endif; ?>
            </h5>
            <?php if (($t['stats'] ?? '') != '') : ?><p class="stats"><?= htmlspecialchars($t['stats']) ?></p><?php endif; ?>
            <?php foreach ($t['text'] as $text) : ?><p><?= htmlspecialchars($text) ?></p><?php endforeach; ?>
            <?php if (isset($t['codex'])) : ?>
                <p class="note"><?= $newText($t['codex']['volume']) ?><?php if (isset($t['codex']['before'])) : ?> The card in the base game says: <?= htmlspecialchars($t['codex']['before']) ?><?php endif; ?></p>
            <?php endif; ?>
        </article>
    <?php };

    $showBreakthrough = function (array $breakthrough): void { ?>
        <article class="technology breakthrough" data-set="te">
            <h5>
                <?= htmlspecialchars($breakthrough['name']) ?>
                <?php if ($breakthrough['synergy'] != []) : ?>
                    <span class="needs" title="Synergy"><?php foreach ($breakthrough['synergy'] as $i => $color) : ?><?= $i == 0 ? '' : '=' ?><i class="dot <?= $color ?>"><?= array_search($color, Technologies::PREREQUISITES) ?></i><?php endforeach; ?></span>
                <?php endif; ?>
            </h5>
            <p class="stats">Breakthrough<?= $breakthrough['synergy'] == [] ? ', no synergy' : ', ' . implode(' and ', $breakthrough['synergy']) . ' synergy' ?></p>
            <?php foreach ($breakthrough['text'] as $text) : ?><p><?= htmlspecialchars($text) ?></p><?php endforeach; ?>
        </article>
    <?php };

    $showFaction = function (string $name, array $cards) use ($showTechnology, $showBreakthrough, $setOf): void {
        $set = $setOf($name); ?>
        <section class="faction"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <h4><?= htmlspecialchars($name) ?></h4>
            <div class="technologies">
                <?php array_walk($cards['technologies'], $showTechnology); ?>
                <?php $showBreakthrough($cards['breakthrough']); ?>
            </div>
        </section>
    <?php };

    // a leader, unit or promissory note
    $showCard = function (string $kind, array $card) use ($badge, $newText): void {
        $only = ['TE' => 'te', 'without TE' => 'no-te'][$card['only'] ?? ''] ?? ''; ?>
        <article class="technology"<?= $only == '' ? '' : ' data-set="' . $only . '"' ?>>
            <p class="kind"><?= $kind ?><?= isset($card['of']) ? ', ' . $card['of'] : '' ?><?= isset($card['title']) ? ': ' . htmlspecialchars($card['title']) : '' ?></p>
            <h5><?= htmlspecialchars($card['name']) ?></h5>
            <?php if (($card['stats'] ?? '') != '') : ?><p class="stats"><?= htmlspecialchars($card['stats']) ?></p><?php endif; ?>
            <?php if (isset($card['unlock'])) : ?><p class="unlock"><strong>Unlock:</strong> <?= htmlspecialchars($card['unlock']) ?></p><?php endif; ?>
            <?php foreach ($card['text'] as $text) : ?><p><?= htmlspecialchars($text) ?></p><?php endforeach; ?>
            <?php if ($only == 'te') : ?>
                <p class="note"><?= $badge('te') ?> New text since Thunder's Edge.</p>
            <?php elseif ($only == 'no-te') : ?>
                <p class="note"><?= $badge('codex') ?> Text since Codex <?= $card['codex'] ?>. The first print in Prophecy of Kings says something else.</p>
            <?php elseif (isset($card['codex'])) : ?>
                <p class="note"><?= $newText($card['codex']) ?></p>
            <?php endif; ?>
            <?php if (isset($card['note'])) : ?><p class="note"><?= htmlspecialchars($card['note']) ?></p><?php endif; ?>
        </article>
    <?php };

    // several short texts on one card
    $showList = function (string $title, array $entries): void { ?>
        <article class="technology">
            <p class="kind"><?= $title ?></p>
            <?php foreach ($entries as $entry) : ?>
                <p><strong><?= htmlspecialchars($entry['name']) ?><?= isset($entry['of']) ? ' (' . $entry['of'] . ')' : '' ?>:</strong> <?= htmlspecialchars(implode(' ', $entry['text'])) ?></p>
            <?php endforeach; ?>
        </article>
    <?php };

    $showSheet = function (string $name, array $sheet) use ($badge, $showCard, $showList, $showTechnology, $showBreakthrough, $setOf): void {
        $set = $setOf($name);
        $faction = Faction::all()[$name];
        $cards = Technologies::ofFactions()[$name];
        $extras = array_filter((new Components(true, true))->extras($name), fn (array $extra) => $extra['name'] != ($sheet['cards']['title'] ?? '')); ?>
        <details class="faction sheet" data-faction="<?= htmlspecialchars($name) ?>"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <summary>
                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" loading="lazy" width="32" height="32" />
                <h4><?= htmlspecialchars($name) ?></h4>
            </summary>
            <dl class="facts">
                <?php foreach (FactionSheets::facts($name) as $label => $text) : ?><div><dt><?= $label ?></dt><dd><?= htmlspecialchars($text) ?></dd></div><?php endforeach; ?>
            </dl>
            <div class="cards">
                <?php $showList('Abilities', $sheet['abilities']); ?>
                <?php foreach ($sheet['flagship'] as $card) { $showCard('Flagship', $card); } ?>
                <?php foreach ($sheet['units'] as $card) { $showCard('Own unit', $card); } ?>
                <div class="group" data-set="pok">
                    <?php foreach ($sheet['mech'] as $card) { $showCard('Mech', $card); } ?>
                    <?php foreach ($sheet['leaders'] as $card) { $showCard(FactionSheets::LEADERS[$card['type']], $card); } ?>
                </div>
                <?php foreach ($sheet['promissory_notes'] as $card) { $showCard('Promissory note', $card); } ?>
                <?php if (isset($sheet['cards'])) { $showList($sheet['cards']['title'], $sheet['cards']['text']); } ?>
                <?php array_walk($cards['technologies'], $showTechnology); ?>
                <?php $showBreakthrough($cards['breakthrough']); ?>
                <?php if ($extras != []) : ?>
                    <article class="technology">
                        <p class="kind">Also part of this faction</p>
                        <?php foreach ($extras as $extra) : $of = ['PoK' => 'pok', 'TE' => 'te'][$extra['set']] ?? ''; ?>
                            <p<?= $of == '' ? '' : ' data-set="' . $of . '"' ?>><?= $extra['count'] ?> <?= htmlspecialchars($extra['name']) ?><?= $extra['details'] == '' ? '' : ' (' . htmlspecialchars($extra['details']) . ')' ?></p>
                        <?php endforeach; ?>
                    </article>
                <?php endif; ?>
            </div>
            <p class="links">
                <a target="_blank" rel="noopener" href="<?= htmlspecialchars($faction->linkToWiki) ?>">Wiki</a>
                <?php if ($faction->guideUrl() != null) : ?><a target="_blank" rel="noopener" href="<?= htmlspecialchars($faction->guideUrl()) ?>">Video guide</a><?php endif; ?>
            </p>
        </details>
    <?php };
?>
<div class="rules-overview<?= $show['pok'] ? '' : ' hide-pok' ?><?= $show['te'] ? '' : ' hide-te' ?>">
    <div class="rules-tools">
        <div class="switch">
            <button type="button" class="small" data-part="game">The game</button>
            <button type="button" class="small" data-part="factions">Factions</button>
            <button type="button" class="small" data-part="technologies">Technologies</button>
        </div>
        <div class="sets">
            <label><input type="checkbox" data-toggle="pok"<?= $show['pok'] ? ' checked' : '' ?> /> Prophecy of Kings</label>
            <label><input type="checkbox" data-toggle="te"<?= $show['te'] ? ' checked' : '' ?> /> Thunder's Edge</label>
        </div>
    </div>

    <div class="part" data-part="game">
        <div class="boxes">
            <section>
                <h4>Setup after the draft</h4>
                <ol>
                    <li>Build the map as shown in the draft, and take your seats.</li>
                    <li>Gather your components<?php if ($draft != null) : ?> with the <a href="<?= url('d/' . $draft->id . '/components') ?>">checklist</a><?php endif; ?>: faction, color, starting units and technologies.</li>
                    <li>Command tokens: 3 tactic, 3 fleet, 2 strategy.</li>
                    <li>Put the custodians token on Mecatol Rex<span data-set="pok"> and a frontier token in each system without planets</span>.</li>
                    <li data-set="te">Put the Thunder's Edge token next to the board with the expedition faceup, and the 3 tiles of The Fracture aside. <?= $badge('te') ?></li>
                    <li>Everyone draws 2 secret objectives and keeps 1.</li>
                    <li>Prepare 5 stage I and 5 stage II objectives, and reveal the first 2.</li>
                </ol>
                <details>
                    <summary>Without a draft: creating the galaxy</summary>
                    <ol>
                        <li>Place Mecatol Rex and the home systems according to the galaxy layout.</li>
                        <li>With 6 players, everyone gets 3 random blue and 2 random red tiles.</li>
                        <li>The speaker places the first tile, then go clockwise. The order reverses each time, so the last player places 2 tiles in a row.</li>
                    </ol>
                    <p>Fill the ring around Mecatol Rex first, then the next one. Anomalies can't be next to each other, and neither can two of the same wormhole, unless there's no other option.</p>
                </details>
            </section>

            <section>
                <h4>Game round</h4>
                <ol>
                    <li><strong>Strategy phase:</strong> choose strategy cards.</li>
                    <li><strong>Action phase:</strong> take turns until everyone has passed.</li>
                    <li><strong>Status phase:</strong> score objectives and clean up.</li>
                    <li><strong>Agenda phase:</strong> vote on 2 agendas. Skip it until someone has taken the custodians token from Mecatol Rex.</li>
                </ol>
                <p>The first player with <strong>10 (or 14) victory points</strong> wins immediately. If two players get there at the same time, initiative order decides. If there's no objective left to reveal, the player with the most points wins.</p>
            </section>

            <section>
                <h4>Strategy phase</h4>
                <p>Starting with the <strong>speaker</strong> and going clockwise, everyone chooses a strategy card: 1 each with 5 or more players, 2 each with 3 or 4 players. The lowest number on your cards is your <strong>initiative</strong>.</p>
                <p>Put 1 trade good on each card that nobody chose. Whoever takes the card later gets them.</p>
            </section>

            <section>
                <h4>Action phase</h4>
                <p>In initiative order, take <strong>1 action</strong> per turn: tactical, strategic or component. You can pass once you've used all of your strategy cards. After passing you can still follow other players' strategy cards.</p>
                <p><strong>Strategic action:</strong> use the primary ability of your strategy card. Clockwise, the others may use the secondary ability, usually for 1 token from their <strong>strategy pool</strong>.</p>
                <p><strong>Component action:</strong> anything that says "Action": some action cards, technologies, faction abilities<span data-set="pok">, leaders</span> and so on.</p>
            </section>

            <section>
                <h4>Tactical action</h4>
                <ol>
                    <li><strong>Activation:</strong> place a token from your <strong>tactic pool</strong> in a system without one of your tokens.</li>
                    <li><strong>Movement:</strong> move ships there, then SPACE CANNON. Ships in systems with your tokens can't move.</li>
                    <li>
                        <strong>Space combat:</strong>
                        <ol>
                            <li>ANTI-FIGHTER BARRAGE (first round only)</li>
                            <li>Announce retreats, the defender first</li>
                            <li>Roll dice and assign hits</li>
                            <li>Retreat, or fight another round</li>
                        </ol>
                    </li>
                    <li>
                        <strong>Invasion:</strong>
                        <ol>
                            <li>BOMBARDMENT</li>
                            <li>Commit ground forces</li>
                            <li>SPACE CANNON of the defender</li>
                            <li>Ground combat until one side is left</li>
                            <li>Gain control of the planet, it's exhausted<span data-set="pok">. Explore it if nobody controlled it</span></li>
                        </ol>
                    </li>
                    <li><strong>Production:</strong> use PRODUCTION in this system.</li>
                </ol>
            </section>

            <section>
                <h4>Status phase</h4>
                <ol>
                    <li>In initiative order, score up to 1 public and 1 secret objective.</li>
                    <li>The speaker reveals the next public objective.</li>
                    <li>Draw 1 action card.</li>
                    <li>Take your command tokens off the board.</li>
                    <li>Gain 2 command tokens and redistribute them all.</li>
                    <li>Ready all cards.</li>
                    <li>Repair all units.</li>
                    <li>Return your strategy cards.</li>
                </ol>
                <p data-set="te">Before step 1, a player with ships in an <strong>entropic scar</strong> can spend 1 token from their strategy pool to gain one of their faction technologies. <?= $badge('te') ?></p>
                <p>To score public objectives, you have to control <strong>all planets in your home system</strong>. Outside of this phase you can only score them with Imperial. You can have 3 secret objectives at most, including the ones you've scored.</p>
            </section>

            <section>
                <h4>Agenda phase</h4>
                <ol>
                    <li>The speaker reveals an agenda. Starting left of the speaker, exhaust planets to vote: their <strong>influence</strong> is your number of votes, all for one outcome. The speaker votes last and breaks ties.</li>
                    <li>Do the same for a second agenda.</li>
                    <li>Ready all planets.</li>
                </ol>
            </section>

            <section class="wide">
                <h4>Strategy cards</h4>
                <table>
                    <thead><tr><th></th><th>Primary</th><th>Secondary</th></tr></thead>
                    <tbody>
                        <tr><th>1 Leadership</th><td>Gain 3 command tokens, and 1 more for every 3 influence you spend.</td><td>Gain 1 command token for every 3 influence you spend. No strategy token needed.</td></tr>
                        <tr><th>2 Diplomacy</th><td>Choose a system with one of your planets, but not Mecatol Rex: each other player places a command token there. Ready 2 of your planets.</td><td>Ready 2 of your planets.</td></tr>
                        <tr><th>3 Politics</th><td>Choose a new speaker. Draw 2 action cards. Look at the top 2 agendas and put each on the top or bottom.</td><td>Draw 2 action cards.</td></tr>
                        <tr data-set="te"><th>4 Construction <?= $badge('te') ?></th><td>Place 1 structure, or use the PRODUCTION of 1 of your space docks. Then place 1 structure.</td><td>Place 1 structure on a planet you control.</td></tr>
                        <tr data-set="no-te"><th>4 Construction</th><td>Place 1 PDS or space dock, then 1 more PDS.</td><td>Put the strategy token in a system, and place 1 PDS or space dock there.</td></tr>
                        <tr><th>5 Trade</th><td>Gain 3 trade goods. Replenish your commodities. Choose players who may replenish for free.</td><td>Replenish your commodities.</td></tr>
                        <tr data-set="te"><th>6 Warfare <?= $badge('te') ?></th><td>Do a tactical action in any system without placing a token, even if yours is already there. Redistribute your command tokens before and after it.</td><td>Use the PRODUCTION of units in your home system.</td></tr>
                        <tr data-set="no-te"><th>6 Warfare</th><td>Take 1 of your command tokens off the board and put it in a pool. Redistribute your command tokens.</td><td>Use the PRODUCTION of 1 space dock in your home system.</td></tr>
                        <tr><th>7 Technology</th><td>Research 1 technology, and another one for 6 resources.</td><td>Research 1 technology for 4 resources.</td></tr>
                        <tr><th>8 Imperial</th><td>Score 1 public objective. Gain 1 victory point if you control Mecatol Rex, otherwise draw 1 secret objective.</td><td>Draw 1 secret objective.</td></tr>
                    </tbody>
                </table>
            </section>

            <section class="wide">
                <h4>Units</h4>
                <table class="units">
                    <thead><tr><th></th><th>Cost</th><th>Combat</th><th>Move</th><th>Capacity</th><th>Abilities</th></tr></thead>
                    <tbody>
                        <tr><th>Fighter</th><td>1 (x2)</td><td>9</td><td></td><td></td><td></td></tr>
                        <tr><th>Destroyer</th><td>1</td><td>9</td><td>2</td><td></td><td>ANTI-FIGHTER BARRAGE 9 (x2)</td></tr>
                        <tr><th>Cruiser</th><td>2</td><td>7</td><td>2</td><td></td><td></td></tr>
                        <tr><th>Carrier</th><td>3</td><td>9</td><td>1</td><td>4</td><td></td></tr>
                        <tr><th>Dreadnought</th><td>4</td><td>5</td><td>1</td><td>1</td><td>SUSTAIN DAMAGE, BOMBARDMENT 5</td></tr>
                        <tr><th>War sun</th><td>12</td><td>3 (x3)</td><td>2</td><td>6</td><td>SUSTAIN DAMAGE, BOMBARDMENT 3 (x3), needs its technology</td></tr>
                        <tr><th>Flagship</th><td>8</td><td colspan="3">on your faction sheet</td><td>SUSTAIN DAMAGE</td></tr>
                        <tr><th>Infantry</th><td>1 (x2)</td><td>8</td><td></td><td></td><td>ground force</td></tr>
                        <tr data-set="pok"><th>Mech</th><td>2</td><td>6</td><td></td><td></td><td>ground force, SUSTAIN DAMAGE</td></tr>
                        <tr><th>PDS</th><td></td><td></td><td></td><td></td><td>structure, PLANETARY SHIELD, SPACE CANNON 6</td></tr>
                        <tr><th>Space dock</th><td></td><td></td><td></td><td></td><td>structure, PRODUCTION: resource value + 2</td></tr>
                    </tbody>
                </table>
                <p>A die hits if it shows the combat value or more. These are the values without upgrades. Some factions have their own units.</p>
                <p>In each system you can have as many non-fighter ships as there are tokens in your <strong>fleet pool</strong>. Fighters and ground forces need <strong>capacity</strong> in space.</p>
            </section>

            <section>
                <h4>Technologies</h4>
                <p>Research with the Technology strategy card. You need the <strong>prerequisites</strong>: the same number of technologies in those colors.</p>
                <p class="legend"><i class="dot blue">B</i> Propulsion <i class="dot green">G</i> Biotic <i class="dot yellow">Y</i> Cybernetic <i class="dot red">R</i> Warfare</p>
                <p>Exhaust a planet with a <strong>technology specialty</strong> to ignore 1 prerequisite of that color.</p>
            </section>

            <section>
                <h4>Planets</h4>
                <p>Exhaust a planet to use <strong>either</strong> its resources, its influence or its technology specialty. Planets you gain are exhausted at first.</p>
                <p>Most planets have a trait, which objectives<span data-set="pok"> and exploration</span> use: <strong>cultural</strong> (blue), <strong>industrial</strong> (green) or <strong>hazardous</strong> (red).</p>
                <p data-set="te">New planets can have two traits or two technology specialties, which count as both. <?= $badge('te') ?></p>
            </section>

            <section>
                <h4>Trading</h4>
                <p><strong>Commodities</strong> are worth nothing until you give them to someone: then they're <strong>trade goods</strong>. Spend each trade good as 1 resource or 1 influence.</p>
                <p>During a player's turn, they can make 1 <strong>transaction</strong> with each neighbor: commodities, trade goods, promissory notes<span data-set="pok"> and relic fragments</span>. During each agenda, they can trade with everyone once. Promises that can't be kept right away aren't binding.</p>
            </section>

            <section>
                <h4>Anomalies and wormholes</h4>
                <ul>
                    <li><strong>Asteroid field:</strong> ships can't enter.</li>
                    <li><strong>Supernova:</strong> ships can't enter.</li>
                    <li><strong>Nebula:</strong> ships can only enter if it's the active system, and leave with move 1. The defender gets +1 in space combat.</li>
                    <li><strong>Gravity rift:</strong> +1 move for ships that leave or pass through it, but they're lost on a roll of 1 to 3.</li>
                    <li data-set="te"><strong>Entropic scar:</strong> unit abilities like SUSTAIN DAMAGE, PRODUCTION or SPACE CANNON don't work inside. <?= $badge('te') ?></li>
                </ul>
                <p>Systems with the same <strong>wormhole</strong> are adjacent.<span data-set="pok"> The wormhole nexus next to the board opens as soon as someone enters it.</span></p>
            </section>

            <section data-set="pok">
                <h4>Leaders and mechs <?= $badge('pok') ?></h4>
                <ul>
                    <li><strong>Agent:</strong> exhaust to use, available from the start.</li>
                    <li><strong>Commander:</strong> unlock first, then it always works. Can be shared with your "Alliance" promissory note.</li>
                    <li><strong>Hero:</strong> unlocked with 3 scored objectives. Can be used once, then it's purged.</li>
                </ul>
                <p>Mechs are strong ground forces with an ability of your faction. DEPLOY places them without producing them.</p>
            </section>

            <section data-set="pok">
                <h4>Exploration <?= $badge('pok') ?></h4>
                <p>If you gain a planet nobody controlled, draw a card for its trait. Some stay attached to the planet.</p>
                <p>Frontier tokens can be explored with Dark Energy Tap or certain abilities.</p>
                <p>Use 3 <strong>relic fragments</strong> of the same type as an action to gain a <strong>relic</strong>. Relics can't be traded, fragments can.</p>
            </section>

            <section data-set="pok te">
                <h4>Legendary planets</h4>
                <p>They come with an ability card, which belongs to whoever controls the planet.</p>
                <p data-set="te">That includes <strong>Mecatol Rex</strong> now: at the end of your turn, exhaust its card and discard 1 secret objective to draw a new one. <?= $badge('te') ?></p>
                <p data-set="te">Planets with a <strong>relic icon</strong> give you a relic the first time someone gains them. <?= $badge('te') ?></p>
            </section>

            <section data-set="te" class="new">
                <h4>The expedition <?= $badge('te') ?></h4>
                <p>At the end of your turn, you may claim 1 free slice of Thunder's Edge. Each has its own price:</p>
                <ul>
                    <li>spend 5 resources</li>
                    <li>spend 5 influence</li>
                    <li>spend 3 trade goods</li>
                    <li>discard 2 action cards</li>
                    <li>discard 1 unscored secret objective</li>
                    <li>exhaust 1 planet with a technology specialty</li>
                </ul>
                <p>With your first slice you gain your <strong>breakthrough</strong>.</p>
                <p>Whoever takes the last slice puts the planet Thunder's Edge in a system without a planet, supernova or printed wormhole. The player with the most slices gets that many infantry on it; the last one decides ties.</p>
            </section>

            <section data-set="te" class="new">
                <h4>Breakthroughs and synergy <?= $badge('te') ?></h4>
                <p>A breakthrough is a strong ability of your faction, and gives you <strong>synergy</strong> between two colors: technologies and specialties of one can count as the other for research and objectives, but never as both at once.</p>
                <p>When you gain it, roll a die: on a <strong>1 or 10</strong>, The Fracture enters play.</p>
            </section>

            <section data-set="te" class="new">
                <h4>The Fracture <?= $badge('te') ?></h4>
                <p>Three systems next to the board, guarded by neutral units. All planets there have a relic, and <strong>Styx</strong> is worth 1 victory point while you control it.</p>
                <p>You get in through <strong>ingress tokens</strong>: those systems are adjacent to every system in The Fracture with an egress. Whoever opened it places one in up to 3 systems with a matching technology specialty for each of their synergy colors. One more goes to Thunder's Edge, or to Mecatol Rex if the expedition isn't over.</p>
                <p><strong>Neutral units</strong> fight whoever enters and always use their unit abilities. Someone else rolls for them.</p>
            </section>

            <section data-set="te" class="new">
                <h4>Space stations <?= $badge('te') ?></h4>
                <p>You gain one when only you have ships in its system, and keep it if they leave. It's exhausted for resources and influence like a planet, but can't hold units and doesn't count as a planet for votes or objectives.</p>
                <ul>
                    <li>+1 commodity value for each station</li>
                    <li>trade with other owners of a station, even if you aren't neighbors</li>
                    <li>exhaust it at any time to turn your commodities into trade goods</li>
                </ul>
            </section>

            <section data-set="te" class="new">
                <h4>Coexisting <?= $badge('te') ?></h4>
                <p>Some abilities let units share a planet with another player's units without combat. The other player keeps the planet, but you count as controlling it when you score objectives.</p>
                <p>Either side can end this by activating the system and committing to a ground combat. If only your units are left, the planet is yours.</p>
            </section>
        </div>
    </div>

    <div class="part" data-part="factions">
        <p>Everything that only one faction has. Heroes are unlocked with 3 scored objectives. Promissory notes go back to their owner after use, unless they say something else.</p>
        <p><input type="search" class="search" placeholder="Search: faction, name or text" aria-label="Search factions" /></p>
        <p class="nothing-found">Nothing found.</p>

        <?php $sheets = FactionSheets::all(); ?>
        <?php foreach ([($draft->isDone ?? false) ? 'Factions in your game' : 'Factions in this draft' => array_intersect_key($sheets, array_flip($inDraft)), $inDraft == [] ? '' : 'Other factions' => array_diff_key($sheets, array_flip($inDraft))] as $title => $group) : ?>
            <?php if ($group != []) : ?>
                <?php if ($title != '') : ?><h3><?= $title ?></h3><?php endif; ?>
                <div class="sheets"><?php foreach ($group as $name => $sheet) { $showSheet($name, $sheet); } ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <div class="part" data-part="technologies">
        <p class="legend">
            The dots are the prerequisites: <i class="dot blue">B</i> Propulsion <i class="dot green">G</i> Biotic <i class="dot yellow">Y</i> Cybernetic <i class="dot red">R</i> Warfare.
            <span data-set="te">With a breakthrough, they're its synergy.</span>
        </p>
        <p><input type="search" class="search" placeholder="Search: name, faction or text" aria-label="Search technologies" /></p>
        <p class="nothing-found">Nothing found.</p>

        <?php if ($inDraft != []) : ?>
            <h3><?= $draft->isDone ? 'Factions in your game' : 'Factions in this draft' ?></h3>
            <?php foreach (array_intersect_key(Technologies::ofFactions(), array_flip($inDraft)) as $name => $cards) {
                $showFaction($name, $cards);
            } ?>
        <?php endif; ?>

        <h3>For all factions</h3>
        <p data-set="te">Thunder's Edge doesn't add technologies for everyone, but it contains the new Codex versions of Magen Defense Grid and X-89 Bacterial Weapon. New are the breakthroughs and the technologies of its factions.</p>
        <?php foreach (Technologies::general() as $color => $technologies) : ?>
            <section class="faction">
                <h4><?= Technologies::COLORS[$color] ?></h4>
                <div class="technologies"><?php array_walk($technologies, $showTechnology); ?></div>
            </section>
        <?php endforeach; ?>

        <h3><?= $inDraft == [] ? 'Factions' : 'Other factions' ?></h3>
        <?php foreach (array_diff_key(Technologies::ofFactions(), array_flip($inDraft)) as $name => $cards) {
            $showFaction($name, $cards);
        } ?>
    </div>

    <div class="credits">
        <h4>Where this comes from</h4>
        <p>
            Everything here is shortened. If it matters, the card or the rulebook decides:
            <a target="_blank" rel="noopener" href="https://images-cdn.fantasyflightgames.com/filer_public/f3/c6/f3c66512-8e19-4f30-a0d4-d7d75701fd37/ti-k0289_learn_to_playcompressed.pdf">Learn to play</a>,
            <a target="_blank" rel="noopener" href="https://images-cdn.fantasyflightgames.com/filer_public/51/55/51552c7f-c05c-445b-84bf-4b073456d008/ti10_pok_living_rules_reference_20_web.pdf">Rules reference</a>,
            <a target="_blank" rel="noopener" href="https://images-cdn.fantasyflightgames.com/filer_public/c4/b9/c4b94e1e-d392-4ef8-a305-a37bb5660be3/ti10_rulebook_web.pdf">Prophecy of Kings</a>,
            <a target="_blank" rel="noopener" href="https://images-cdn.fantasyflightgames.com/filer_public/ca/e7/cae7706f-cdb5-4ee1-a20c-7f76a13d135c/te_rulebook_web.pdf">Thunder's Edge</a>.
            For tricky questions, many pages of the <a target="_blank" rel="noopener" href="https://twilight-imperium.fandom.com/wiki/Twilight_Imperium_Wiki">Twilight Imperium Wiki</a> have notes.
        </p>
        <p>
            Based on the rules and technologies summaries of <a target="_blank" rel="noopener" href="https://acodcha.github.io/ti4-adjutant/">TI4 Adjutant</a> by <a target="_blank" rel="noopener" href="https://github.com/acodcha/ti4-adjutant">Alexandre Coderre-Chabot</a>,
            used under <a target="_blank" rel="noopener" href="https://creativecommons.org/licenses/by/4.0/">CC BY 4.0</a>.
            Changes: turned into text, shortened and corrected in places; leaders, exploration, strategy cards, units, anomalies, Thunder's Edge, factions, faction technologies and breakthroughs were added.
            The card data of the factions was checked with the one of the <a target="_blank" rel="noopener" href="https://github.com/AsyncTI4/TI4_map_generator_bot">AsyncTI4 bot</a>.
            Twilight Imperium belongs to Fantasy Flight Games, this page isn't official.
        </p>
    </div>
</div>
