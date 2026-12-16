<?php
    /**
     * Only links: the PDFs belong to the publishers and the 3D models to their designers, whose licences can forbid
     * sharing them anywhere else, changed versions included.
     */
    use App\Http\Language;

    $ffg = 'https://cdn.svc.asmodee.net/production-fantasyflightgames/uploads/2026/08/';
    $asmodee = 'https://asmodee-resources.azureedge.net/media/germanyprod/Produkte/Twillight%20Imperium/Downloads/';

    // name => [label, link, size in MB]
    $german = [
        'Spielregeln' => [['PDF', $asmodee . 'TWI_IV_Regelheft.pdf', 17.6]],
        'Referenzhandbuch 2.0' => [['PDF', $asmodee . 'TI4_Living_Rules_Reference_v2.0_DE.pdf', 18.9]],
        "Thunder's Edge" => [['PDF', 'https://gamers-hq.de/media/pdf/eb/ca/ec/twilight-imperium-thunders-edge-841333135324-regel.pdf', 11.4]],
        "Twilight's Fall" => [['PDF', 'https://gamers-hq.de/media/pdf/e8/48/d4/twilight-imperium-thunders-edge-841333135324-twilight-fall-regel.pdf', 9.0]],
    ];
    $rulebooks = [
        'Learn to Play' => [['PDF', $ffg . 'ti-k0289_learn_to_play_2020_web.pdf', 15.7]],
        'Living Rules Reference 2.0' => [['PDF', $ffg . 'ti10_pok_living_rules_reference_20_web.pdf', 4.2]],
        'Prophecy of Kings' => [['PDF', $ffg . 'ti10_rulebook_web-good.pdf', 9.5]],
        "Thunder's Edge" => [['PDF', $ffg . 'te_rulebook_web.pdf', 11.0]],
        "Twilight's Fall" => [['PDF', $ffg . 'te_twilights_fall_rulebook_web.pdf', 9.0]],
    ];
    $codices = [
        'Codex I: Ordinian' => [[t('Rules'), $ffg . 'ti_codex_1_rules_compressed.pdf', 10.8], [t('Cards'), $ffg . 'ti_codex_1_cards_crop_marks.pdf', 9.5]],
        'Codex II: Affinity' => [[t('Rules'), $ffg . 'ti_codex_ii_rules_web.pdf', 15.6], [t('Cards'), $ffg . 'ti_codex_2_cards.pdf', 24.9]],
        'Codex III: Vigil' => [[t('Rules'), $ffg . 'ti_codex_volume_3_vigil_v2_1-compressed.pdf', 13.6], [t('Cards'), $ffg . 'ti_codex_3_cards.pdf', 62.2]],
        'Codex IV: Liberation' => [[t('Rules'), $ffg . 'ti_codex_4_rules.pdf', 13.3], [t('Cards'), $ffg . 'ti_codex_4_cards.pdf', 12.4]],
        'Codex 4.5' => [[t('Technology cards'), $ffg . 'codex_45_technology_card_updates.pdf', 4.0]],
        'Omega' => [[t('Technology cards'), $ffg . 'ti4_omega_technologies.pdf', 3.3]],
    ];
    $stories = ['Guide to the Imperium' => [['PDF', $ffg . 'guide_to_the_imperium_10_web.pdf', 22.8]]];

    $showFiles = function (array $files, string $language = 'en'): void { ?>
        <ul class="downloads">
            <?php foreach ($files as $name => $links) : ?>
                <li>
                    <span lang="<?= $language ?>"><?= htmlspecialchars($name) ?></span>
                    <div class="files">
                        <?php foreach ($links as [$label, $link, $size]) : ?>
                            <a class="btn small quiet" target="_blank" rel="noopener" href="<?= htmlspecialchars($link) ?>" aria-label="<?= htmlspecialchars($name . ': ' . $label) ?>"><?= $label ?> <small><?= number_format($size, 1, Language::current() == 'de' ? ',' : '.') ?> MB</small></a>
                        <?php endforeach; ?>
                    </div>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php };

    $showGerman = function () use ($german, $showFiles): void { ?>
        <h4><?= t('Rulebooks in German') ?></h4>
        <?php $showFiles($german, 'de'); ?>
        <p class="help"><?= t('From Asmodee. The last two are on the website of the shop Gamer\'s HQ.') ?></p>
    <?php };
?>
<div class="tab" id="downloads">
    <div class="content-wrap">
        <div class="card reading">
            <h2><?= t('Official PDFs') ?></h2>
            <?php if (Language::current() == 'de') $showGerman(); ?>

            <h4><?= t('Rulebooks in English') ?></h4>
            <?php $showFiles($rulebooks); ?>
            <p class="help"><?= t('Twilight\'s Fall is a way to play of its own that comes with Thunder\'s Edge.') ?></p>

            <h4><?= t('Codices') ?></h4>
            <?php $showFiles($codices); ?>
            <p class="help"><?= t('Free additions with new and changed cards to print yourself, in English.') ?></p>

            <h4><?= t('Stories') ?></h4>
            <?php $showFiles($stories); ?>
            <p class="help"><?= t('The history of the galaxy and its factions, in English.') ?></p>

            <?php if (Language::current() != 'de') $showGerman(); ?>

            <p><?= t('Everything else is at %s.', '<a target="_blank" rel="noopener" href="https://www.fantasyflightgames.com/product/twilight-imperium-fourth-edition/">Fantasy Flight Games</a>') ?></p>
        </div>

        <div class="card reading">
            <h2><?= t('3D prints') ?></h2>

            <h4><?= t('Raised frame') ?></h4>
            <p><?= t('A frame for the galaxy, on a raised stand. There are two add-ons for it.') ?></p>
            <div class="buttons">
                <a class="btn small quiet" target="_blank" rel="noopener" href="https://makerworld.com/en/models/1993497-twilight-imperium-4-galaxy-frame-and-raised-stand#profileId-2145557"><?= t('Frame and stand') ?></a>
                <a class="btn small quiet" target="_blank" rel="noopener" href="https://makerworld.com/en/models/2080215-ti4-frame-addon-fracture#profileId-2247708"><?= t('Add-on: Fracture') ?></a>
                <a class="btn small quiet" target="_blank" rel="noopener" href="https://makerworld.com/en/models/2085752-ti4-frame-addon-wormhole-tokens#profileId-2254259"><?= t('Add-on: wormhole tokens') ?></a>
            </div>

            <h4><?= t('Strategy card tray') ?></h4>
            <p><?= t('A tray for the strategy card holders by the same designer. It needs a printer with a large bed. For others there\'s a smaller one with the card holders, which are linked on that page.') ?></p>
            <div class="buttons">
                <a class="btn small quiet" target="_blank" rel="noopener" href="https://makerworld.com/en/models/2782020-strategy-cards-tray-for-twilight-imperium-4th-ed#profileId-3092132"><?= t('Tray') ?></a>
            </div>

            <h4><?= t('Organizer') ?></h4>
            <p><?= t('Keeps the base game, Prophecy of Kings and Thunder\'s Edge in order. The files to print it cost money.') ?></p>
            <div class="buttons">
                <a class="btn small quiet" target="_blank" rel="noopener" href="https://www.etsy.com/de-en/listing/4390510023/ti4-pok-thunders-edge-organizer-digital"><?= t('Buy on Etsy') ?></a>
            </div>
        </div>
    </div>
</div>
