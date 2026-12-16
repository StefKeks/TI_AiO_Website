<?php /** @var \App\TwilightImperium\GalacticEvent $galacticEvent */ ?>
<span class="event-name"><?= htmlspecialchars(t($galacticEvent->name)) ?></span>
<span class="complexity" role="img" aria-label="<?= t('Complexity %s of 3', $galacticEvent->complexity) ?>" title="<?= t('Complexity %s of 3', $galacticEvent->complexity) ?>">
    <?php for ($i = 1; $i <= 3; $i++) : ?><i<?= $i <= $galacticEvent->complexity ? ' class="on"' : '' ?>></i><?php endfor; ?>
</span>