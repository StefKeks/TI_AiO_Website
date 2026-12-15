<?php
    /** @var \App\Draft\Settings $settings */
    $galacticEvents = array_intersect_key(
        \App\TwilightImperium\GalacticEvent::all(),
        array_flip($settings->galacticEvents),
    );
?>
<?php if (! empty($galacticEvents)) : ?>
    <div class="galactic-events">
        <h3><?= $galacticEventsTitle ?? 'Galactic Events' ?></h3>
        <?php foreach ($galacticEvents as $galacticEvent) : ?>
            <details>
                <summary><?= htmlspecialchars($galacticEvent->name) ?> (complexity <?= $galacticEvent->complexity ?>)</summary>
                <p><?= implode('<br />', array_map('htmlspecialchars', $galacticEvent->effect)) ?></p>
            </details>
            <?php if ($galacticEvent->draftNote != null) : ?>
                <p><strong>Note:</strong> <?= htmlspecialchars($galacticEvent->draftNote) ?></p>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
