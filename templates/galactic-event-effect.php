<?php /** @var \App\TwilightImperium\GalacticEvent $galacticEvent */ ?>
<dl class="event-effect">
    <?php foreach ($galacticEvent->effect as $label => $text) : ?>
        <div<?= $label == 'Action' ? ' class="action"' : '' ?>>
            <dt><?= htmlspecialchars(t($label)) ?></dt>
            <dd><?= htmlspecialchars(t($text)) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
<?php if ($galacticEvent->draftNote != null) : ?>
    <p class="event-note"><strong><?= t('For this draft:') ?></strong> <?= htmlspecialchars(t($galacticEvent->draftNote)) ?></p>
<?php endif; ?>