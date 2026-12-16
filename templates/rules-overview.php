<?php
    /**
     * The rules on one page, all factions and all technologies. Used in the tab of the form and the draft, and by /rules.
     *
     * Based on TI4 Adjutant by Alexandre Coderre-Chabot (CC BY 4.0), see the credits at the bottom.
     *
     * @var ?\App\Draft\Draft $draft shows what's used in this draft, everything if there is none
     */

    use App\Http\Language;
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
    $badge = fn (string $set) => '<span class="set set-' . $set . '">' . t($badges[$set]) . '</span>';
    $newText = fn (string $codex) => $badge('codex') . ' ' . t('New text since Codex %s, which is also in the box of Thunder\'s Edge.', $codex);
    // most players know some cards only by their English name, and it makes them easier to find
    $original = fn (string $name) => t($name) == $name ? '' : ' <small class="original" lang="en">' . htmlspecialchars($name) . '</small>';
    $setOf = function (string $name): string {
        $edition = Faction::all()[$name]->edition ?? null;

        return $name == Keleres::NAME || $edition == Edition::PROPHECY_OF_KINGS ? 'pok' : ($edition == Edition::THUNDERS_EDGE ? 'te' : '');
    };

    $showTechnology = function (array $t) use ($newText, $original): void {
        $set = ['TE' => 'te', 'without TE' => 'no-te'][$t['only'] ?? ''] ?? (($t['set'] ?? '') == 'PoK' ? 'pok' : ''); ?>
        <article class="technology color-<?= $t['color'] ?>"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <h5>
                <span><?= htmlspecialchars(t($t['name'])) ?><?= $original($t['name']) ?></span>
                <?php if ($t['needs'] != '') : ?>
                    <span class="needs" title="<?= t('Prerequisites') ?>"><?php foreach (str_split($t['needs']) as $letter) : ?><i class="dot <?= Technologies::PREREQUISITES[$letter] ?>"><?= $letter ?></i><?php endforeach; ?></span>
                <?php endif; ?>
            </h5>
            <?php if (($t['stats'] ?? '') != '') : ?><p class="stats"><?= htmlspecialchars(t($t['stats'])) ?></p><?php endif; ?>
            <?php foreach ($t['text'] as $text) : ?><p><?= htmlspecialchars(t($text)) ?></p><?php endforeach; ?>
            <?php if (isset($t['codex'])) : ?>
                <p class="note"><?= $newText($t['codex']['volume']) ?><?php if (isset($t['codex']['before'])) : ?> <?= t('The card in the base game says:') ?> <?= htmlspecialchars(t($t['codex']['before'])) ?><?php endif; ?></p>
            <?php endif; ?>
        </article>
    <?php };

    $showBreakthrough = function (array $breakthrough) use ($original): void { ?>
        <article class="technology breakthrough" data-set="te">
            <h5>
                <span><?= htmlspecialchars(t($breakthrough['name'])) ?><?= $original($breakthrough['name']) ?></span>
                <?php if ($breakthrough['synergy'] != []) : ?>
                    <span class="needs" title="<?= t('Synergy') ?>"><?php foreach ($breakthrough['synergy'] as $i => $color) : ?><?= $i == 0 ? '' : '=' ?><i class="dot <?= $color ?>"><?= array_search($color, Technologies::PREREQUISITES) ?></i><?php endforeach; ?></span>
                <?php endif; ?>
            </h5>
            <p class="stats"><?= t('Breakthrough') ?>, <?= $breakthrough['synergy'] == [] ? t('no synergy') : t('%s synergy', implode(' ' . t('and') . ' ', array_map(fn (string $color) => t($color), $breakthrough['synergy']))) ?></p>
            <?php foreach ($breakthrough['text'] as $text) : ?><p><?= htmlspecialchars(t($text)) ?></p><?php endforeach; ?>
        </article>
    <?php };

    $showFaction = function (string $name, array $cards) use ($showTechnology, $showBreakthrough, $setOf, $original): void {
        $set = $setOf($name); ?>
        <section class="faction"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <h4><?= htmlspecialchars(t($name)) ?><?= $original($name) ?></h4>
            <div class="technologies">
                <?php array_walk($cards['technologies'], $showTechnology); ?>
                <?php $showBreakthrough($cards['breakthrough']); ?>
            </div>
        </section>
    <?php };

    // a leader, unit or promissory note
    $showCard = function (string $kind, array $card) use ($badge, $newText, $original): void {
        $only = ['TE' => 'te', 'without TE' => 'no-te'][$card['only'] ?? ''] ?? ''; ?>
        <article class="technology"<?= $only == '' ? '' : ' data-set="' . $only . '"' ?>>
            <p class="kind"><?= t($kind) ?><?= isset($card['of']) ? ', ' . t($card['of']) : '' ?><?= isset($card['title']) ? ': ' . htmlspecialchars(t($card['title'])) : '' ?></p>
            <h5><span><?= htmlspecialchars(t($card['name'])) ?><?= $original($card['name']) ?></span></h5>
            <?php if (($card['stats'] ?? '') != '') : ?><p class="stats"><?= htmlspecialchars(t($card['stats'])) ?></p><?php endif; ?>
            <?php if (isset($card['unlock'])) : ?><p class="unlock"><strong><?= t('Unlock:') ?></strong> <?= htmlspecialchars(t($card['unlock'])) ?></p><?php endif; ?>
            <?php foreach ($card['text'] as $text) : ?><p><?= htmlspecialchars(t($text)) ?></p><?php endforeach; ?>
            <?php if ($only == 'te') : ?>
                <p class="note"><?= $badge('te') ?> <?= t('New text since Thunder\'s Edge.') ?></p>
            <?php elseif ($only == 'no-te') : ?>
                <p class="note"><?= $badge('codex') ?> <?= t('Text since Codex %s. The first print in Prophecy of Kings says something else.', $card['codex']) ?></p>
            <?php elseif (isset($card['codex'])) : ?>
                <p class="note"><?= $newText($card['codex']) ?></p>
            <?php endif; ?>
            <?php if (isset($card['note'])) : ?><p class="note"><?= htmlspecialchars(t($card['note'])) ?></p><?php endif; ?>
        </article>
    <?php };

    // several short texts on one card
    $showList = function (string $title, array $entries) use ($original): void { ?>
        <article class="technology">
            <p class="kind"><?= t($title) ?></p>
            <?php foreach ($entries as $entry) : ?>
                <p><strong><?= htmlspecialchars(t($entry['name'])) ?><?= $original($entry['name']) ?><?= isset($entry['of']) ? ' (' . t($entry['of']) . ')' : '' ?>:</strong> <?= htmlspecialchars(implode(' ', array_map(fn (string $text) => t($text), $entry['text']))) ?></p>
            <?php endforeach; ?>
        </article>
    <?php };

    $showSheet = function (string $name, array $sheet) use ($badge, $showCard, $showList, $showTechnology, $showBreakthrough, $setOf, $original): void {
        $set = $setOf($name);
        $faction = Faction::all()[$name];
        $cards = Technologies::ofFactions()[$name];
        $extras = array_filter((new Components(true, true))->extras($name), fn (array $extra) => $extra['name'] != ($sheet['cards']['title'] ?? '')); ?>
        <details class="faction sheet" data-faction="<?= htmlspecialchars($name) ?>"<?= $set == '' ? '' : ' data-set="' . $set . '"' ?>>
            <summary>
                <img src="<?= url('img/factions/ti_' . $faction->id . '.png') ?>" alt="" loading="lazy" width="32" height="32" />
                <h4><?= htmlspecialchars(t($name)) ?><?= $original($name) ?></h4>
            </summary>
            <dl class="facts">
                <?php foreach (FactionSheets::facts($name) as $label => $text) : ?><div><dt><?= t($label) ?></dt><dd><?= htmlspecialchars(t_list($text)) ?></dd></div><?php endforeach; ?>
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
                        <p class="kind"><?= t('Also part of this faction') ?></p>
                        <?php foreach ($extras as $extra) : $of = ['PoK' => 'pok', 'TE' => 'te'][$extra['set']] ?? ''; ?>
                            <p<?= $of == '' ? '' : ' data-set="' . $of . '"' ?>><?= $extra['count'] ?> <?= htmlspecialchars(t($extra['name'])) ?><?= $extra['details'] == '' ? '' : ' (' . htmlspecialchars(t($extra['details'])) . ')' ?></p>
                        <?php endforeach; ?>
                    </article>
                <?php endif; ?>
            </div>
            <p class="links">
                <a target="_blank" rel="noopener" href="<?= htmlspecialchars($faction->linkToWiki) ?>">Wiki</a>
                <?php if ($faction->guideUrl() != null) : ?><a target="_blank" rel="noopener" href="<?= htmlspecialchars($faction->guideUrl()) ?>"><?= t('Video guide') ?></a><?php endif; ?>
            </p>
        </details>
    <?php };
?>
<div class="rules-overview<?= $show['pok'] ? '' : ' hide-pok' ?><?= $show['te'] ? '' : ' hide-te' ?>">
    <div class="rules-tools">
        <div class="switch">
            <button type="button" class="small" data-part="game"><?= t('The game') ?></button>
            <button type="button" class="small" data-part="factions"><?= t('Factions') ?></button>
            <button type="button" class="small" data-part="technologies"><?= t('Technologies') ?></button>
        </div>
        <div class="sets">
            <label><input type="checkbox" data-toggle="pok"<?= $show['pok'] ? ' checked' : '' ?> /> <?= t('Prophecy of Kings') ?></label>
            <label><input type="checkbox" data-toggle="te"<?= $show['te'] ? ' checked' : '' ?> /> <?= t('Thunder\'s Edge') ?></label>
        </div>
    </div>

    <div class="part" data-part="game">
        <?php include 'templates/rules-game.' . Language::current() . '.php'; ?>
    </div>

    <div class="part" data-part="factions">
        <p><?= t('Everything that only one faction has. Heroes are unlocked with 3 scored objectives. Promissory notes go back to their owner after use, unless they say something else.') ?></p>
        <p><input type="search" class="search" placeholder="<?= t('Search: faction, name or text') ?>" aria-label="<?= t('Search factions') ?>" /></p>
        <p class="nothing-found"><?= t('Nothing found.') ?></p>

        <?php $sheets = FactionSheets::all(); ?>
        <?php foreach ([($draft->isDone ?? false) ? 'Factions in your game' : 'Factions in this draft' => array_intersect_key($sheets, array_flip($inDraft)), $inDraft == [] ? '' : 'Other factions' => array_diff_key($sheets, array_flip($inDraft))] as $title => $group) : ?>
            <?php if ($group != []) : ?>
                <?php if ($title != '') : ?><h3><?= t($title) ?></h3><?php endif; ?>
                <div class="sheets"><?php foreach ($group as $name => $sheet) { $showSheet($name, $sheet); } ?></div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>

    <div class="part" data-part="technologies">
        <p class="legend">
            <?= t('The dots are the prerequisites:') ?> <i class="dot blue">B</i> <?= t('Propulsion') ?> <i class="dot green">G</i> <?= t('Biotic') ?> <i class="dot yellow">Y</i> <?= t('Cybernetic') ?> <i class="dot red">R</i> <?= t('Warfare|color') ?>.
            <span data-set="te"><?= t('With a breakthrough, they\'re its synergy.') ?></span>
        </p>
        <p><input type="search" class="search" placeholder="<?= t('Search: name, faction or text') ?>" aria-label="<?= t('Search technologies') ?>" /></p>
        <p class="nothing-found"><?= t('Nothing found.') ?></p>

        <?php if ($inDraft != []) : ?>
            <h3><?= $draft->isDone ? t('Factions in your game') : t('Factions in this draft') ?></h3>
            <?php foreach (array_intersect_key(Technologies::ofFactions(), array_flip($inDraft)) as $name => $cards) {
                $showFaction($name, $cards);
            } ?>
        <?php endif; ?>

        <h3><?= t('For all factions') ?></h3>
        <p data-set="te"><?= t('Thunder\'s Edge doesn\'t add technologies for everyone, but it contains the new Codex versions of Magen Defense Grid and X-89 Bacterial Weapon. New are the breakthroughs and the technologies of its factions.') ?></p>
        <?php foreach (Technologies::general() as $color => $technologies) : ?>
            <section class="faction">
                <h4><?= t(Technologies::COLORS[$color] . '|color') ?></h4>
                <div class="technologies"><?php array_walk($technologies, $showTechnology); ?></div>
            </section>
        <?php endforeach; ?>

        <h3><?= $inDraft == [] ? t('Factions') : t('Other factions') ?></h3>
        <?php foreach (array_diff_key(Technologies::ofFactions(), array_flip($inDraft)) as $name => $cards) {
            $showFaction($name, $cards);
        } ?>
    </div>

    <div class="credits">
        <?php include 'templates/rules-credits.' . Language::current() . '.php'; ?>
    </div>
</div>
