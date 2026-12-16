<?php
    /** @var \App\Draft\Settings $settings */
    $galacticEvents = array_intersect_key(
        \App\TwilightImperium\GalacticEvent::all(),
        array_flip($settings->galacticEvents),
    );
?>
<?php if (! empty($galacticEvents)) : ?>
    <section class="galactic-events">
        <h3><?= $galacticEventsTitle ?? (count($galacticEvents) == 1 ? t('Galactic event') : t('Galactic events')) ?></h3>
        <div class="event-cards">
            <?php foreach ($galacticEvents as $galacticEvent) : ?>
                <details class="event-card">
                    <summary>
                        <?php include 'templates/galactic-event-title.php'; ?>
                        <span class="event-summary"><?= htmlspecialchars(t($galacticEvent->summary)) ?></span>
                    </summary>
                    <?php include 'templates/galactic-event-effect.php'; ?>
                </details>
            <?php endforeach; ?>
        </div>
    </section>
<?php endif; ?>