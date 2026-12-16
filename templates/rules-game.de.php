<?php
    /**
     * The part about the game of the rules overview. There's one file for each language, with the same html in all of them.
     *
     * The terms are the ones of the official German rules.
     *
     * @var ?\App\Draft\Draft $draft
     * @var callable $badge shows which expansion something is from
     */
?>
<div class="boxes">
    <section>
        <h4>Spielaufbau nach dem Draft</h4>
        <ol>
            <li>Baut den Spielplan wie im Draft gezeigt auf und setzt euch auf eure Plätze.</li>
            <li>Sucht euer Spielmaterial zusammen<?php if ($draft != null) : ?> (dafür gibt es die <a href="<?= url('d/' . $draft->id . '/components') ?>">Checkliste</a>)<?php endif; ?>: Fraktion, Farbe, Starteinheiten und Technologien.</li>
            <li>Kommandomarker: 3 Taktik, 3 Flotte, 2 Strategie.</li>
            <li>Legt den Hütermarker auf Mecatol Rex<span data-set="pok"> und einen Wilder-Raum-Marker in jedes System ohne Planeten</span>.</li>
            <li data-set="te">Legt den Thunder's-Edge-Marker mit der Expedition nach oben neben den Spielplan und die 3 Tafeln der Zerbrochenen Dimension bereit. <?= $badge('te') ?></li>
            <li>Alle ziehen 2 geheime Aufträge und behalten 1.</li>
            <li>Legt 5 Aufträge der Stufe I und 5 der Stufe II bereit und deckt die ersten 2 auf.</li>
        </ol>
        <details>
            <summary>Ohne Draft: die Galaxie erschaffen</summary>
            <ol>
                <li>Platziert Mecatol Rex und die Heimat-Systeme wie im Galaxie-Aufbau gezeigt.</li>
                <li>Zu sechst erhalten alle 3 zufällige blaue und 2 zufällige rote Tafeln.</li>
                <li>Der Sprecher platziert die erste Tafel, dann geht es im Uhrzeigersinn weiter. Danach wechselt jedes Mal die Richtung, der letzte Spieler platziert also 2 Tafeln nacheinander.</li>
            </ol>
            <p>Füllt zuerst den Ring um Mecatol Rex, dann den nächsten. Anomalien dürfen nicht aneinander angrenzen, zwei gleiche Wurmlöcher auch nicht, außer es geht nicht anders.</p>
        </details>
    </section>

    <section>
        <h4>Spielrunde</h4>
        <ol>
            <li><strong>Strategiephase:</strong> Strategiekarten wählen.</li>
            <li><strong>Aktionsphase:</strong> reihum Züge machen, bis alle gepasst haben.</li>
            <li><strong>Statusphase:</strong> Aufträge werten und aufräumen.</li>
            <li><strong>Agendaphase:</strong> über 2 Agenden abstimmen. Sie entfällt, bis jemand den Hütermarker von Mecatol Rex genommen hat.</li>
        </ol>
        <p>Wer zuerst <strong>10 (oder 14) Siegpunkte</strong> hat, gewinnt sofort. Schaffen das zwei Spieler gleichzeitig, entscheidet die Initiativreihenfolge. Kann kein Auftrag mehr aufgedeckt werden, gewinnt der Spieler mit den meisten Punkten.</p>
    </section>

    <section>
        <h4>Strategiephase</h4>
        <p>Beginnend mit dem <strong>Sprecher</strong> und dann im Uhrzeigersinn wählen alle eine Strategiekarte: je 1 ab 5 Spielern, je 2 mit 3 oder 4 Spielern. Die niedrigste Zahl auf deinen Karten ist deine <strong>Initiative</strong>.</p>
        <p>Legt 1 Handelsware auf jede Karte, die niemand gewählt hat. Wer die Karte später nimmt, erhält sie.</p>
    </section>

    <section>
        <h4>Aktionsphase</h4>
        <p>In Initiativreihenfolge macht jeder pro Zug <strong>1 Aktion</strong>: Taktik-, Strategie- oder Materialaktion. Du darfst passen, sobald du alle deine Strategiekarten genutzt hast. Danach kannst du bei den Strategiekarten anderer Spieler trotzdem noch mitmachen.</p>
        <p><strong>Strategieaktion:</strong> Nutze die Primärfähigkeit deiner Strategiekarte. Im Uhrzeigersinn dürfen die anderen die Sekundärfähigkeit nutzen, meist für 1 Marker aus ihrem <strong>Strategiepool</strong>.</p>
        <p><strong>Materialaktion:</strong> alles, wo „Aktion“ steht: manche Aktionskarten, Technologien, Fraktionsfähigkeiten<span data-set="pok">, Anführer</span> und so weiter.</p>
    </section>

    <section>
        <h4>Taktikaktion</h4>
        <ol>
            <li><strong>Aktivierung:</strong> Platziere einen Marker aus deinem <strong>Taktikpool</strong> in ein System ohne einen deiner Marker.</li>
            <li><strong>Bewegung:</strong> Bewege Schiffe dorthin, dann WELTRAUMKANONE. Schiffe in Systemen mit deinen Markern können sich nicht bewegen.</li>
            <li>
                <strong>Raumkampf:</strong>
                <ol>
                    <li>JÄGERABWEHR (nur in der ersten Runde)</li>
                    <li>Rückzug ankündigen, der Verteidiger zuerst</li>
                    <li>Würfeln und Treffer zuordnen</li>
                    <li>Zurückziehen oder eine weitere Runde kämpfen</li>
                </ol>
            </li>
            <li>
                <strong>Einmarsch:</strong>
                <ol>
                    <li>BOMBARDEMENT</li>
                    <li>Bodentruppen entsenden</li>
                    <li>WELTRAUMKANONE des Verteidigers</li>
                    <li>Bodenkampf, bis nur eine Seite übrig ist</li>
                    <li>Kontrolle über den Planeten erlangen, er ist erschöpft<span data-set="pok">. Erkunde ihn, wenn ihn niemand kontrolliert hat</span></li>
                </ol>
            </li>
            <li><strong>Produktion:</strong> Setze PRODUKTION in diesem System ein.</li>
        </ol>
    </section>

    <section>
        <h4>Statusphase</h4>
        <ol>
            <li>In Initiativreihenfolge bis zu 1 öffentlichen und 1 geheimen Auftrag werten.</li>
            <li>Der Sprecher deckt den nächsten öffentlichen Auftrag auf.</li>
            <li>1 Aktionskarte ziehen.</li>
            <li>Eigene Kommandomarker vom Spielplan nehmen.</li>
            <li>2 Kommandomarker nehmen und alle umverteilen.</li>
            <li>Alle Karten spielbereit machen.</li>
            <li>Alle Einheiten reparieren.</li>
            <li>Strategiekarten zurücklegen.</li>
        </ol>
        <p data-set="te">Vor Schritt 1 darf ein Spieler mit Schiffen in einer <strong>Entropischen Narbe</strong> 1 Marker aus seinem Strategiepool ausgeben, um eine seiner Fraktionstechnologien zu erhalten. <?= $badge('te') ?></p>
        <p>Um öffentliche Aufträge zu werten, musst du <strong>alle Planeten in deinem Heimat-System</strong> kontrollieren. Außerhalb dieser Phase kannst du sie nur mit Imperium werten. Du darfst höchstens 3 geheime Aufträge haben, die schon gewerteten eingeschlossen.</p>
    </section>

    <section>
        <h4>Agendaphase</h4>
        <ol>
            <li>Der Sprecher deckt eine Agenda auf. Beginnend links vom Sprecher erschöpft ihr Planeten, um abzustimmen: Ihr <strong>Einfluss</strong> ist die Zahl deiner Stimmen, alle für eine Alternative. Der Sprecher stimmt zuletzt ab und entscheidet bei Gleichstand.</li>
            <li>Dasselbe noch einmal mit einer zweiten Agenda.</li>
            <li>Alle Planeten spielbereit machen.</li>
        </ol>
    </section>

    <section class="wide">
        <h4>Strategiekarten</h4>
        <table>
            <thead><tr><th></th><th>Primär</th><th>Sekundär</th></tr></thead>
            <tbody>
                <tr><th>1 Führungsstärke</th><td>Nimm 3 Kommandomarker und 1 weiteren für je 3 Einfluss, die du ausgibst.</td><td>Nimm 1 Kommandomarker für je 3 Einfluss, die du ausgibst. Kostet keinen Strategiemarker.</td></tr>
                <tr><th>2 Diplomatie</th><td>Wähle ein System mit einem deiner Planeten, aber nicht Mecatol Rex: Jeder andere Spieler platziert dort einen Kommandomarker. Mache 2 deiner Planeten spielbereit.</td><td>Mache 2 deiner Planeten spielbereit.</td></tr>
                <tr><th>3 Politik</th><td>Wähle einen neuen Sprecher. Ziehe 2 Aktionskarten. Sieh dir die obersten 2 Agenden an und lege jede nach oben oder unten.</td><td>Ziehe 2 Aktionskarten.</td></tr>
                <tr data-set="te"><th>4 Infrastruktur <?= $badge('te') ?></th><td>Platziere 1 Gebäude oder setze PRODUKTION 1 deiner Raumwerften ein. Platziere dann 1 Gebäude.</td><td>Platziere 1 Gebäude auf einen Planeten, den du kontrollierst.</td></tr>
                <tr data-set="no-te"><th>4 Infrastruktur</th><td>Platziere 1 PVS oder 1 Raumwerft, dann 1 weiteres PVS.</td><td>Platziere den Strategiemarker in ein System und dort 1 PVS oder 1 Raumwerft.</td></tr>
                <tr><th>5 Handel</th><td>Nimm 3 Handelswaren. Fülle deine Massenprodukte auf. Wähle Spieler, die ihre kostenlos auffüllen dürfen.</td><td>Fülle deine Massenprodukte auf.</td></tr>
                <tr data-set="te"><th>6 Kriegsführung <?= $badge('te') ?></th><td>Führe eine Taktikaktion in einem beliebigen System durch, ohne einen Marker zu platzieren, auch wenn dort schon einer von dir liegt. Verteile deine Kommandomarker davor und danach um.</td><td>Setze PRODUKTION von Einheiten in deinem Heimat-System ein.</td></tr>
                <tr data-set="no-te"><th>6 Kriegsführung</th><td>Nimm 1 deiner Kommandomarker vom Spielplan und lege ihn in einen Pool. Verteile deine Kommandomarker um.</td><td>Setze PRODUKTION 1 Raumwerft in deinem Heimat-System ein.</td></tr>
                <tr><th>7 Technologie</th><td>Erforsche 1 Technologie und für 6 Ressourcen eine weitere.</td><td>Erforsche 1 Technologie für 4 Ressourcen.</td></tr>
                <tr><th>8 Imperium</th><td>Werte 1 öffentlichen Auftrag. Erhalte 1 Siegpunkt, wenn du Mecatol Rex kontrollierst, ziehe sonst 1 geheimen Auftrag.</td><td>Ziehe 1 geheimen Auftrag.</td></tr>
            </tbody>
        </table>
    </section>

    <section class="wide">
        <h4>Einheiten</h4>
        <table class="units">
            <thead><tr><th></th><th>Kosten</th><th>Kampf</th><th>Bewegung</th><th>Kapazität</th><th>Fähigkeiten</th></tr></thead>
            <tbody>
                <tr><th>Jäger</th><td>1 (x2)</td><td>9</td><td></td><td></td><td></td></tr>
                <tr><th>Zerstörer</th><td>1</td><td>9</td><td>2</td><td></td><td>JÄGERABWEHR 9 (x2)</td></tr>
                <tr><th>Kreuzer</th><td>2</td><td>7</td><td>2</td><td></td><td></td></tr>
                <tr><th>Träger</th><td>3</td><td>9</td><td>1</td><td>4</td><td></td></tr>
                <tr><th>Schlachtschiff</th><td>4</td><td>5</td><td>1</td><td>1</td><td>SCHADENSRESISTENZ, BOMBARDEMENT 5</td></tr>
                <tr><th>Kriegssonne</th><td>12</td><td>3 (x3)</td><td>2</td><td>6</td><td>SCHADENSRESISTENZ, BOMBARDEMENT 3 (x3), braucht ihre Technologie</td></tr>
                <tr><th>Flaggschiff</th><td>8</td><td colspan="3">auf deinem Fraktionsbogen</td><td>SCHADENSRESISTENZ</td></tr>
                <tr><th>Infanterie</th><td>1 (x2)</td><td>8</td><td></td><td></td><td>Bodentrupp</td></tr>
                <tr data-set="pok"><th>Mech</th><td>2</td><td>6</td><td></td><td></td><td>Bodentrupp, SCHADENSRESISTENZ</td></tr>
                <tr><th>PVS</th><td></td><td></td><td></td><td></td><td>Gebäude, PLANETARER SCHILD, WELTRAUMKANONE 6</td></tr>
                <tr><th>Raumwerft</th><td></td><td></td><td></td><td></td><td>Gebäude, PRODUKTION: Ressourcenwert + 2</td></tr>
            </tbody>
        </table>
        <p>Ein Würfel trifft, wenn er den Kampfwert oder mehr zeigt. Das sind die Werte ohne Aufwertungen. Manche Fraktionen haben eigene Einheiten.</p>
        <p>In jedem System darfst du so viele Nicht-Jäger-Schiffe haben, wie Marker in deinem <strong>Flottenpool</strong> liegen. Jäger und Bodentruppen brauchen im Weltraumbereich <strong>Kapazität</strong>.</p>
    </section>

    <section>
        <h4>Technologien</h4>
        <p>Forsche mit der Strategiekarte Technologie. Du brauchst die <strong>Voraussetzungen</strong>: ebenso viele Technologien in diesen Farben.</p>
        <p class="legend"><i class="dot blue">B</i> Antriebstechnik <i class="dot green">G</i> Biotechnik <i class="dot yellow">Y</i> Kybernetik <i class="dot red">R</i> Militärtechnik</p>
        <p>Erschöpfe einen Planeten mit einer <strong>Technologie-Spezialisierung</strong>, um 1 Voraussetzung dieser Farbe zu ignorieren.</p>
    </section>

    <section>
        <h4>Planeten</h4>
        <p>Erschöpfe einen Planeten, um <strong>entweder</strong> seine Ressourcen, seinen Einfluss oder seine Technologie-Spezialisierung zu nutzen. Neu erlangte Planeten sind zuerst erschöpft.</p>
        <p>Die meisten Planeten haben ein Merkmal, das für Aufträge<span data-set="pok"> und Erkundung</span> wichtig ist: <strong>kulturell</strong> (blau), <strong>industriell</strong> (grün) oder <strong>gefährlich</strong> (rot).</p>
        <p data-set="te">Neue Planeten können zwei Merkmale oder zwei Technologie-Spezialisierungen haben, die als beide zählen. <?= $badge('te') ?></p>
    </section>

    <section>
        <h4>Handel</h4>
        <p><strong>Massenprodukte</strong> sind nichts wert, bis du sie jemandem gibst: Dann sind sie <strong>Handelswaren</strong>. Jede Handelsware kannst du als 1 Ressource oder 1 Einfluss ausgeben.</p>
        <p>Während seines Zuges darf ein Spieler mit jedem Nachbarn 1 <strong>Transaktion</strong> durchführen: Massenprodukte, Handelswaren, Vertragskarten<span data-set="pok"> und Reliktfragmente</span>. Bei jeder Agenda darf er einmal mit allen handeln. Versprechen, die nicht sofort eingelöst werden können, sind nicht bindend.</p>
    </section>

    <section>
        <h4>Anomalien und Wurmlöcher</h4>
        <ul>
            <li><strong>Asteroidenfeld:</strong> Schiffe können nicht hinein.</li>
            <li><strong>Supernova:</strong> Schiffe können nicht hinein.</li>
            <li><strong>Nebel:</strong> Schiffe können nur hinein, wenn er das aktive System ist, und verlassen ihn mit Bewegung 1. Der Verteidiger erhält im Raumkampf +1.</li>
            <li><strong>Gravitationsstrudel:</strong> +1 Bewegung für Schiffe, die ihn verlassen oder durchqueren, aber bei einem Wurf von 1 bis 3 sind sie verloren.</li>
            <li data-set="te"><strong>Entropische Narbe:</strong> Einheitenfähigkeiten wie SCHADENSRESISTENZ, PRODUKTION oder WELTRAUMKANONE funktionieren darin nicht. <?= $badge('te') ?></li>
        </ul>
        <p>Systeme mit dem gleichen <strong>Wurmloch</strong> grenzen aneinander an.<span data-set="pok"> Der Wurmloch-Nexus neben dem Spielplan öffnet sich, sobald jemand ihn betritt.</span></p>
    </section>

    <section data-set="pok">
        <h4>Anführer und Mechs <?= $badge('pok') ?></h4>
        <ul>
            <li><strong>Agent:</strong> zum Nutzen erschöpfen, von Anfang an verfügbar.</li>
            <li><strong>Commander:</strong> zuerst freischalten, dann wirkt er immer. Kann mit deiner Vertragskarte „Allianz“ geteilt werden.</li>
            <li><strong>Held:</strong> wird mit 3 gewerteten Aufträgen freigeschaltet. Kann einmal genutzt werden, dann wird er vernichtet.</li>
        </ul>
        <p>Mechs sind starke Bodentruppen mit einer Fähigkeit deiner Fraktion. EINSATZ platziert sie, ohne dass du sie produzieren musst.</p>
    </section>

    <section data-set="pok">
        <h4>Erkundung <?= $badge('pok') ?></h4>
        <p>Wenn du einen Planeten erlangst, den niemand kontrolliert hat, ziehe eine Karte für sein Merkmal. Manche bleiben an den Planeten angelegt.</p>
        <p>Wilder-Raum-Marker können mit Nullpunktenergie-Reaktor oder bestimmten Fähigkeiten erkundet werden.</p>
        <p>Gib als Aktion 3 <strong>Reliktfragmente</strong> derselben Art ab, um ein <strong>Relikt</strong> zu erhalten. Relikte können nicht gehandelt werden, Fragmente schon.</p>
    </section>

    <section data-set="pok te">
        <h4>Legendäre Planeten</h4>
        <p>Zu ihnen gehört eine Fähigkeitskarte. Sie gehört dem, der den Planeten kontrolliert.</p>
        <p data-set="te">Das gilt jetzt auch für <strong>Mecatol Rex</strong>: Erschöpfe am Ende deines Zuges seine Karte und lege 1 geheimen Auftrag ab, um einen neuen zu ziehen. <?= $badge('te') ?></p>
        <p data-set="te">Planeten mit einem <strong>Relikt-Symbol</strong> geben dir ein Relikt, wenn jemand sie zum ersten Mal erlangt. <?= $badge('te') ?></p>
    </section>

    <section data-set="te" class="new">
        <h4>Die Expedition <?= $badge('te') ?></h4>
        <p>Am Ende deines Zuges darfst du 1 freies Stück von Thunder's Edge beanspruchen. Jedes hat seinen eigenen Preis:</p>
        <ul>
            <li>5 Ressourcen ausgeben</li>
            <li>5 Einfluss ausgeben</li>
            <li>3 Handelswaren ausgeben</li>
            <li>2 Aktionskarten ablegen</li>
            <li>1 nicht gewerteten geheimen Auftrag ablegen</li>
            <li>1 Planeten mit einer Technologie-Spezialisierung erschöpfen</li>
        </ul>
        <p>Mit deinem ersten Stück erhältst du deinen <strong>Quantensprung</strong>.</p>
        <p>Wer das letzte Stück nimmt, platziert den Planeten Thunder's Edge in ein System ohne Planeten, Supernova oder aufgedrucktes Wurmloch. Der Spieler mit den meisten Stücken erhält ebenso viel Infanterie darauf. Bei Gleichstand entscheidet, wer das letzte genommen hat.</p>
    </section>

    <section data-set="te" class="new">
        <h4>Quantensprünge und Synergie <?= $badge('te') ?></h4>
        <p>Ein Quantensprung ist eine starke Fähigkeit deiner Fraktion und gibt dir <strong>Synergie</strong> zwischen zwei Farben: Technologien und Spezialisierungen der einen können beim Forschen und für Aufträge als die andere zählen, aber nie als beide gleichzeitig.</p>
        <p>Wenn du ihn erhältst, wirf einen Würfel: Bei einer <strong>1 oder 10</strong> kommt die Zerbrochene Dimension ins Spiel.</p>
    </section>

    <section data-set="te" class="new">
        <h4>Die Zerbrochene Dimension <?= $badge('te') ?></h4>
        <p>Drei Systeme neben dem Spielplan, bewacht von neutralen Einheiten. Alle Planeten dort haben ein Relikt, und <strong>Styx</strong> ist 1 Siegpunkt wert, solange du ihn kontrollierst.</p>
        <p>Hinein kommt ihr durch <strong>Zugangsmarker</strong>: Diese Systeme grenzen an jedes System in der Zerbrochenen Dimension mit einem Ausgang an. Wer sie geöffnet hat, platziert für jede seiner Synergie-Farben je einen Marker in bis zu 3 Systeme mit einer passenden Technologie-Spezialisierung. Ein weiterer kommt auf Thunder's Edge, oder auf Mecatol Rex, wenn die Expedition noch läuft.</p>
        <p><strong>Neutrale Einheiten</strong> kämpfen gegen alle, die hineinkommen, und setzen ihre Einheitenfähigkeiten immer ein. Jemand anderes würfelt für sie.</p>
    </section>

    <section data-set="te" class="new">
        <h4>Raumstationen <?= $badge('te') ?></h4>
        <p>Du erhältst eine, wenn nur du Schiffe in ihrem System hast, und behältst sie, wenn sie abfliegen. Sie wird wie ein Planet für Ressourcen und Einfluss erschöpft, kann aber keine Einheiten aufnehmen und zählt bei Abstimmungen und Aufträgen nicht als Planet.</p>
        <ul>
            <li>+1 Massenprodukte-Wert für jede Station</li>
            <li>handle mit anderen Besitzern einer Station, auch wenn ihr keine Nachbarn seid</li>
            <li>erschöpfe sie jederzeit, um deine Massenprodukte in Handelswaren umzuwandeln</li>
        </ul>
    </section>

    <section data-set="te" class="new">
        <h4>Koexistieren <?= $badge('te') ?></h4>
        <p>Manche Fähigkeiten lassen Einheiten ohne Kampf auf einem Planeten mit den Einheiten eines anderen Spielers stehen. Der andere Spieler behält den Planeten, aber du zählst beim Werten von Aufträgen so, als würdest du ihn kontrollieren.</p>
        <p>Beide Seiten können das beenden, indem sie das System aktivieren und sich zu einem Bodenkampf entschließen. Wenn nur noch deine Einheiten übrig sind, gehört der Planet dir.</p>
    </section>
</div>
