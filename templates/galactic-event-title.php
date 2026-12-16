<?php /** @var \App\TwilightImperium\GalacticEvent $galacticEvent */ ?>
<span class="event-name"><?= htmlspecialchars($galacticEvent->name) ?></span>
<span class="complexity" role="img" aria-label="Complexity <?= $galacticEvent->complexity ?> of 3" title="Complexity <?= $galacticEvent->complexity ?> of 3">
    <?php for ($i = 1; $i <= 3; $i++) : ?><i<?= $i <= $galacticEvent->complexity ? ' class="on"' : '' ?>></i><?php endfor; ?>
</span>