<?php /** @var \App\TwilightImperium\GalacticEvent $galacticEvent */ ?>
<dl class="event-effect">
    <?php foreach ($galacticEvent->effect as $label => $text) : ?>
        <div<?= $label == 'Action' ? ' class="action"' : '' ?>>
            <dt><?= htmlspecialchars($label) ?></dt>
            <dd><?= htmlspecialchars($text) ?></dd>
        </div>
    <?php endforeach; ?>
</dl>
<?php if ($galacticEvent->draftNote != null) : ?>
    <p class="event-note"><strong>For this draft:</strong> <?= htmlspecialchars($galacticEvent->draftNote) ?></p>
<?php endif; ?>