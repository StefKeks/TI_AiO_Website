<h4>Was muss ich machen, wenn ich dran bin?</h4>
<p>
    Du wählst entweder eine Fraktion, einen Slice oder eine Position relativ zum Sprecher.<br />
    Wenn du eine Fraktion noch nicht kennst, zeigt dir „Details“ neben ihrem Namen alles, was sie hat: Fähigkeiten, Anführer, Einheiten, Vertragskarte und Technologien.
</p>

<h4>Kann ich eine Benachrichtigung bekommen, wenn ich dran bin?</h4>
<p>
    Ja: Wähle deinen Namen und tippe dann oben im Draft oder im Spiel auf „Benachrichtigungen“. Du bekommst eine, wenn du dran bist, auch wenn die Seite geschlossen ist. Das geht auf bis zu 5 Geräten pro Name, und du kannst es an derselben Stelle wieder ausschalten.<br />
    Auf einem iPhone oder iPad musst du die Website zuerst als App installieren.
</p>

<h4>Kann ich das als App installieren?</h4>
<p>
    Ja, ganz ohne App Store. Wenn dein Browser es kann, steht unter „Mehr“ der Punkt „Als App installieren“. In Chrome und Edge reicht das. Auf einem iPhone oder iPad öffnest du die Seite in Safari, tippst auf „Teilen“ und wählst „Zum Home-Bildschirm“.<br />
    Die App ist diese Website mit eigenem Symbol und ohne Adresszeile. Die Regelübersicht funktioniert auch ohne Internet. Drafts und Spiele brauchen eine Verbindung, weil alle gemeinsam daran etwas ändern.
</p>

<?php if (($daysToKeep = (int) env('KEEP_DRAFTS_DAYS', 180)) > 0) : ?>
    <h4>Wie lange werden Drafts gespeichert?</h4>
    <p>
        Drafts werden gelöscht, wenn <?= $daysToKeep ?> Tage lang niemand etwas daran geändert hat, zusammen mit allen Passwörtern. Nur anonyme Statistiken bleiben erhalten.
    </p>
<?php endif; ?>

<h4>Was ist ein Milty Draft?</h4>

<p>
    <em>(von miltydraft.com, übersetzt)</em>
</p>

<p>
    Milty Draft ist eine Methode, um eine Partie <i>Twilight Imperium: Vierte Edition<sup>®</sup></i> mit der Erweiterung <i>Prophezeiung der Könige<sup>®</sup></i> von Fantasy Flight Games<sup>™</sup> vorzubereiten (diese Website gehört nicht dazu).
    Die Spieler bauen damit eine Karte, wählen ihre Fraktion und legen die Sitzordnung fest, und das möglichst ausgewogen.
</p>
<p>
    Der Draft dauert drei Runden. In jeder Runde wählen alle Spieler entweder a) ihre Fraktion, b) einen Teil der Karte (Slice) oder c) ihre Position am Tisch (auch die des Sprechers), bis sie von allem eins haben.
    In der ersten Runde ist die Reihenfolge zufällig. In der zweiten Runde wird rückwärts gewählt, in der dritten wieder wie in der ersten. Die Reihenfolge geht also hin und her wie beim Pflügen.
    Wenn alle gewählt haben, wird die Karte aus den Slices zusammengesetzt, und das eigentliche Spiel kann beginnen.
</p>
<p>
    Jeder Slice besteht aus fünf Systemen, das Heimat-System des Spielers nicht mitgezählt. Das sind die vier Systeme, die näher an seinem Heimat-System liegen als an jedem anderen
    (zwei im äußeren Ring, eins im mittleren und eins im inneren), und das System im zweiten Ring, das gleich weit von seinem Heimat-System und dem des linken Nachbarn entfernt ist. Die Slices werden mit einem Stufensystem ungefähr ausgeglichen. Jede Systemtafel mit blauer Rückseite gehört zu einer von drei Stufen. Jeder Slice bekommt zufällig eine Tafel aus jeder Stufe und dazu zwei Tafeln mit roter Rückseite. Jeder Slice muss ein Minimum an Einfluss und Ressourcen erreichen,
    und auch für die Summe gibt es ein Minimum und ein Maximum. Außerdem enthält kein Slice zwei Wurmlöcher derselben Art oder zwei Anomalien nebeneinander.
    Auf Wunsch enthält der Draft auch eine Mindestanzahl legendärer Planeten und Wurmlöcher jeder Art. Werden diese Bedingungen nicht erfüllt,
    werden neue Slices erstellt. Wegen der Art, wie die Slices zusammengesetzt werden, können trotzdem zwei Anomalien nebeneinanderliegen, wenn sie am Rand von
    zwei Slices sind.
</p>

<h4>Was bedeutet „optimaler Wert“?</h4>
<p>
    Beim „optimalen Wert“ eines Planeten zählt nur der höhere seiner beiden Werte, Ressourcen oder Einfluss. Der andere zählt als null.
    Sind beide gleich hoch, zählt von beiden jeweils die Hälfte.
    Ein Beispiel: Starpoint mit 3/1 zählt als 3/0, Corneeq mit 1/2 als 0/2 und Rigel III mit 1/1 als ½/½.
</p>
<p>
    Der optimale Wert eines Systems ist dann einfach die Summe der optimalen Werte aller seiner Planeten.
</p>

<h4>Warum nur fünf Spieler ohne Prophezeiung der Könige?</h4>
<p>
    Technisch wären bis zu sechs möglich (mehr geht auf keinen Fall, weil das Basisspiel nur 12 rote Tafeln hat). Darum sind es nur fünf:<br />
    Im Moment bekommt jeder Slice eine Tafel aus der oberen, eine aus der mittleren und eine aus der unteren Stufe und dazu 2 rote. In den Stufen, die ich habe (von miltydraft.com, wo man sich das, nehme ich an, gut überlegt hat), gibt es für das Basisspiel nur 5 Tafeln der mittleren Stufe.<br />
    Also: Wenn ich bei Spielen ohne die Erweiterung ganz auf die Stufen verzichte, gingen auch sechs. Ich habe vor, das *irgendwie* einzubauen,<br />
    aber dafür muss ich tiefer ins System eingreifen und mir überlegen, wie ich das ganze Durcheinander verständlich erkläre (ohne alles mit noch mehr Hilfetexten vollzustopfen).<br />
    Vielleicht baue ich das noch ein, und dann gehen auch sechs. Ich arbeite mich durch Rückmeldungen und Wünsche, aber ich habe auch noch einen richtigen Job.
</p>

<h4>Woher bekommen die Keleres des Rates ihr Heimat-System?</h4>
<p>
    Sie haben kein eigenes: Sie benutzen Heimat-System, Marker und Held der Mentak, der Xxcha oder der Silberschwingen, je nachdem, wen davon niemand spielt. Sobald alle eine Fraktion haben, wählt der Spieler der Keleres oben auf der Seite des Drafts eine davon aus. Danach steht sie auf der Karte und in der Checkliste für das Spielmaterial.<br />
    Ohne Heimat-System können die Keleres nicht spielen, also muss mindestens eine dieser drei Fraktionen frei bleiben. Wenn es so weit kommt, lässt dich der Draft die letzte nicht wählen (oder die Keleres nicht, wenn alle drei vergeben sind).
</p>

<h4>Was brauche ich aus den Schachteln?</h4>
<p>
    Sobald der Draft fertig ist, gibt es für jeden Spieler eine Checkliste für das Spielmaterial: eine Liste mit allem, was zu deiner Fraktion gehört, eine für alles in deiner Farbe, und was du vor der ersten Runde auf den Tisch legst. Du kannst abhaken, was du hast, sie drucken oder sie nach dem Spiel zum Einräumen benutzen.
</p>

<h4>Wie können wir Fraktionen verbannen?</h4>
<p>
    Öffne „Fraktionen verbannen“, wenn du einen Draft erstellst. Zuerst werden Fraktionen gezogen, und davon verbannt ihr welche:
</p>
<ul>
    <li><strong>Abstimmung:</strong> Alle stimmen geheim ab, und die Fraktionen mit den meisten Stimmen werden verbannt. Bei Gleichstand entscheiden die Ersatzstimmen.</li>
    <li><strong>Abstimmung mit Punkten:</strong> Genauso, aber deine erste Wahl bekommt mehr Punkte als deine letzte.</li>
    <li><strong>Jeder verbannt, reihum:</strong> Ein Spieler nach dem anderen verbannt eine Fraktion, und alle können es sehen. Für jemanden, der nicht da ist, können das Admins machen.</li>
    <li><strong>Jeder verbannt, geheim:</strong> Alle verbannen gleichzeitig, und das Ergebnis wird am Ende gezeigt.</li>
</ul>
<p>Mit „Keine Wiederholungen“ könnt ihr auch weglassen, was in früheren Spielen gespielt wurde.</p>

<h4>Können wir ändern, wer an welchem Tisch sitzt?</h4>
<p>
    Ja, wenn „Admins dürfen Spieler vor dem Start umsetzen“ eingeschaltet ist. Admins tippen neben einem Spieler auf „Umsetzen“ und wählen, wer den Platz mit ihm tauscht. So bleiben alle Tische gleich groß. Jeder Admin kann den eigenen Tisch festlegen, der Veranstalter alle. Abstimmung und Draft beginnen, wenn jeder Tisch festgelegt ist.
</p>

<h4>Was kann der Spielverlauf?</h4>
<p>
    Sobald der Draft fertig ist, könnt ihr das Spiel beginnen: Namen, Fraktionen, Plätze und galaktische Ereignisse sind schon eingetragen. Er merkt sich Strategiekarten, Züge, Phasen, Aufträge, Siegpunkte, den Sprecher und wie lange alle überlegen.<br />
    Alle, die ihren Namen gewählt haben, können ihn auf dem eigenen Handy benutzen, oder eine Person macht das für den ganzen Tisch. Alles lässt sich rückgängig machen, und im Protokoll steht, wer was eingetragen hat. Was normalerweise nicht erlaubt ist, geht trotzdem, weil manche Karten die Regeln brechen.
</p>

<h4>Wie sieht es mit dem Datenschutz aus?</h4>
<p>
    Links sind für alle offen, die sie haben. Deshalb gibt es eigentlich keine Garantie, dass etwas privat bleibt. Überlege dir also, was du als Spielernamen einträgst.<br />
    Wenn du Benachrichtigungen einschaltest, erstellt dein Browser dafür eine Adresse bei seinem Hersteller (zum Beispiel Google, Apple oder Mozilla), die mit dem Draft gespeichert wird. Sie wird gelöscht, wenn du sie ausschaltest, oder zusammen mit dem Draft.<br />
    Sonst sammeln wir keine persönlichen Daten von dir.
</p>

<h4>Was passiert, wenn ich meinen Namen wähle?</h4>
<p>
    Sobald du mit „Das bin ich“ einen Namen gewählt hast, merkt sich dein Browser das für diesen Draft. Du musst die Seite also nicht die ganze Zeit offen lassen. <br />
    Wenn du an den Browser oder das Gerät nicht mehr herankommst, kann der Admin für dich wählen.<br />
    Für Admins gilt aber ungefähr dasselbe. Wenn also ihr beide gleichzeitig nicht mehr herankommt, habt ihr ziemliches Pech.
</p>

<h4>Können Spieler auch Admins sein?</h4>
<p>
    Ja, wer den Draft erstellt hat (der Veranstalter), kann sie bestimmen: entweder beim Erstellen oder später mit „Spieler verwalten“ auf der Seite des Drafts. Beliebig viele Spieler können Admin sein, aber wenn ihr das einmal benutzt, behält jeder Tisch mindestens einen.<br />
    Sie können für andere wählen, Wahlen rückgängig machen, Namen freigeben, die Reihenfolge der Spieler ändern und den Spielverlauf neu beginnen, aber nur am eigenen Tisch. Slices und Fraktionen sind an allen Tischen gleich, bei mehreren Tischen kann sie also nur der Veranstalter ändern. Nur der Veranstalter kann Admins bestimmen.<br />
    Admin ist man mit dem Namen: Wer ihn zuerst wählt, ist der Admin. Admins sollten ihren Namen deshalb früh wählen, am besten mit einem Passwort.
</p>

<h4>Das Ding ist großartig!</h4>
<p>
    Das ist zwar keine Frage, aber danke für die Begeisterung!<br />
    Diese Website beruht auf miltydraft.com (man könnte auch sagen: ist komplett davon abgeschrieben), aber mit Links, die man teilen kann, und mit Drafts, die für mehrere Leute und über mehrere Sitzungen gespeichert bleiben.<br />
    Danke auch an <a href="https://github.com/KeeganW/ti4">KeeganW</a> für die gut aufbereiteten Daten und die Bilder der Systemtafeln, und an Farthom für die zusätzliche Beratung zur Sicherheit.<br /><br />
    Ich habe nichts mit Fantasy Flight oder Twilight Imperium zu tun. Entschuldigung, falls ich hier etwas mache, was das Urheberrecht nicht erlaubt.
</p>

<h4>Das Ding ist totaler Müll! / Es fehlt Funktion X, die ich unbedingt brauche!</h4>
<p>
    Erstens: unhöflich.<br />
    Zweitens: Ja, hier gibt es viele Probleme und einiges, was ich noch nicht eingebaut habe, klar.<br />
    Der Code ist auf <a href="https://github.com/shenanigans-be/miltydraft" target="_blank">GitHub</a>, wenn du einen Fehler melden oder sogar mithelfen willst!
</p>

<h4>Oh nein, ich habe etwas falsch gemacht! Wie bekomme ich das wieder hin?</h4>
<p>
    Du kannst den Admin bitten, die letzte Wahl rückgängig zu machen. Den Knopf dafür gibt es im Protokoll (unter „Mehr“).
</p>
