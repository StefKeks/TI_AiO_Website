<?php
    $link = fn (string $url, string $text): string => '<a target="_blank" rel="noopener" href="' . $url . '">' . $text . '</a>';
?>
<div class="tab" id="credits">
    <div class="content-wrap">
        <div class="card reading">
            <h2><?= t('Credits') ?></h2>
            <p><?= t('This website only exists because others did most of the work first. Thank you!') ?></p>

            <h4>Milty Draft</h4>
            <p><?= t(
                'The original of this website, by %s. The draft, the slices and the map come from there, and the code is on %s. It\'s based on %s, which brought the Milty Draft to the web.',
                $link('https://milty.shenanigans.be/', 'shenanigans.be'),
                $link('https://github.com/shenanigans-be/miltydraft', 'GitHub'),
                $link('https://miltydraft.com/', 'miltydraft.com'),
            ) ?></p>

            <h4>TI4 Adjutant</h4>
            <p><?= t(
                'The rules overview is based on %s by %s, used under %s. What we changed is at the end of the rules.',
                $link('https://acodcha.github.io/ti4-adjutant/', 'TI4 Adjutant'),
                $link('https://github.com/acodcha/ti4-adjutant', 'Alexandre Coderre-Chabot'),
                $link('https://creativecommons.org/licenses/by/4.0/', 'CC BY 4.0'),
            ) ?></p>

            <h4>TI Assistant</h4>
            <p><?= t(
                '%s helps you through the whole game and was an inspiration for this website. Many German names of cards come from there too.',
                $link('https://ti-assistant.com/', 'TI Assistant'),
            ) ?></p>

            <h4><?= t('Also thanks to') ?></h4>
            <ul>
                <li><?= t('%s for the data and pictures of the system tiles', $link('https://github.com/KeeganW/ti4', 'KeeganW')) ?></li>
                <li><?= t('the %s bot, which we checked the cards of the factions with', $link('https://github.com/AsyncTI4/TI4_map_generator_bot', 'AsyncTI4')) ?></li>
                <li><?= t('Cardboard Crash Course for the videos under %s', '<a href="#tutorials">' . t('Tutorials') . '</a>') ?></li>
                <li><?= t('everyone who designed the 3D prints under %s', '<a href="#downloads">' . t('Downloads') . '</a>') ?></li>
            </ul>

            <p class="help"><?= t('Twilight Imperium belongs to Fantasy Flight Games. This website isn\'t official.') ?></p>
        </div>
    </div>
</div>
