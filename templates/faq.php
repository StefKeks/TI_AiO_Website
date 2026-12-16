<div class="tab" id="faq">
    <div class="content-wrap">
        <div class="card reading question">
        <h2>FAQ</h2>
        <?php if (\App\Http\Language::current() != 'en') : ?><p class="help"><?= t('Only available in English.') ?></p><?php endif; ?>

        <h4>What am I supposed to do when it's my turn?</h4>
        <p>
            You should pick either a faction, a slice or a position relative to speaker.<br />
            If you don't know a faction yet, "Details" next to its name shows everything it has: abilities, leaders, units, promissory note and technologies.
        </p>

        <h4>Can I get a notification when it's my turn?</h4>
        <p>
            Yes: claim your name, then tap "Notifications" at the top of the draft or the game. You'll get one when it's your turn, even if the page is closed. That works on up to 5 devices per name, and you can turn it off in the same place.<br />
            On an iPhone or iPad, you have to install the website as an app first.
        </p>

        <h4>Can I install this as an app?</h4>
        <p>
            Yes, without an app store. If your browser supports it, there's "Install as an app" under "More". In Chrome and Edge that's enough. On an iPhone or iPad, open the page in Safari, tap the Share button and choose "Add to Home Screen".<br />
            The app is this website with its own icon and without the address bar. The rules overview also works without internet. Drafts and games need a connection, because everyone changes them together.
        </p>

        <?php if (($daysToKeep = (int) env('KEEP_DRAFTS_DAYS', 180)) > 0) : ?>
            <h4>How long are drafts saved?</h4>
            <p>
                Drafts are deleted once nobody has changed them for <?= $daysToKeep ?> days, including any passwords. Only anonymous statistics are kept.
            </p>
        <?php endif; ?>

        <h4>What is a milty draft?</h4>

        <p>
            <em>(from miltydraft.com)</em>
        </p>

        <p>
            Milty Draft is a method for setting up a game of <i>Twilight Imperium: Fourth Edition<sup>®</sup></i> with the <i>Prophecy of Kings<sup>®</sup></i> expansion, by Fantasy Flight Games<sup>™</sup> (not affiliated with this website).
            It allows players to build a map, choose their faction, and organise a seating order in a balanced manner.
        </p>
        <p>
            The draft takes place over three rounds. Every round, all players get to pick their a) faction or b) map slice or c) table position (including the speaker position) until they have one of each.
            The order that players make these choices is random in the first round. The second round picks are done in the reverse order, and the third round reverts to the same order as the first round, making a boustrophedon draft.
            Once all players have made their choice, the map is assembled from the slices, and players can start the game proper.
        </p>
        <p>
            Each slice consists of five systems, excluding a player’s home system. These comprise of the four systems closer to that player’s home system than any other player’s
            (two in the outer ring, one in the middle ring, and one in the inner ring), as well as the system in ring two that is equidistant to that player’s home system and the home system of the player on their left. The slices are roughly balanced using a tiered system of tiles. Each blue–backed tile is assigned one of three tiers. Then, each slice is randomly assigned one tile from each tier, along with two red–back tiles. Each slice must meet a minimum influence and resource threshold,
            as well as a minimum and maximum total threshold. In addition, slices cannot contain two of the same type of wormhole, or anomalies next to one another.
            There is an option to force the draft to include a minimum number of legendary planets, and wormholes of each type. Should these conditions not be met,
            then another set of slices is generated. Because of the way slices are assembled, anomalies may be placed next to one another if they were on the borders of
            two slices.
        </p>

        <h4>What does "optimal value" mean?</h4>
        <p>
            The “Optimal Value” of a planet is calculated by using the higher of its resource value and influence value as that value, and the other value as zero.
            If both of the planet’s resource value and influence value are equal, half that value is used for both of its optimal values.
            For example, Starpoint, a 3/1, is treated as 3/0, Corneeq, a 1/2, is treated as 0/2, and Rigel III, a 1/1, is treated as ½/½.
        </p>
        <p>
            The optimal value of a system, then, is just the total of all the planet's optimal values.
        </p>

        <h4>Why only five players without PoK?</h4>
        <p>
            Technically it could go up to six (6 is a hard limit because there are only 12 red tiles in the base game), but here's why only five:<br />
            The way slices are generated now is that each slice gets a top-, middle- and lower-tier tile + 2 red ones. And in the tiers I have (from miltydraft.com, who — I assume — did their homework) only have 5 middle-tier tiles listed for the base game.<br />
            SO: if I completely leave out the tier-system for non-PoK games, it could do six. and I'm planning to implement that in *some* way,<br />
            but it involves some deeper-level tinkering and also figuring out how to communicate this whole mess above clearly to anyone using these settings (without cluttering up the whole thing with even more help-text than it already has).<br />
            I might implement all this and you'll be able to go up to six, I'm working my way through feedback and feature requests, but I also have a day job.
        </p>

        <h4>How do the Council Keleres get their home system?</h4>
        <p>
            They don't have one of their own: they use the home system, tokens and hero of the Mentak, the Xxcha or the Argent Flight, whichever of them nobody plays. As soon as everyone has a faction, the player of the Keleres chooses one at the top of the draft page. After that it's on the map and in the component checklist.<br />
            The Keleres can't play without one, so at least one of these three factions has to stay free. If it comes to that, the draft doesn't let you pick the last one (or the Keleres, if all three are taken).
        </p>

        <h4>What do I need from the boxes?</h4>
        <p>
            Once the draft is done, there's a component checklist for every player. It has one list with everything that belongs to your faction, one for everything in your color, and what you put on the table before the first round. You can tick what you have, print it, or use it to pack up after the game.
        </p>

        <h4>How can we ban factions?</h4>
        <p>
            Open "Faction bans" when you create a draft. Factions are drawn first, and you ban from these:
        </p>
        <ul>
            <li><strong>Vote:</strong> everyone votes in secret, and the factions with the most votes are banned. Backup votes settle a tie.</li>
            <li><strong>Vote with points:</strong> the same, but your first choice gets more points than your last.</li>
            <li><strong>Own ban, in turns:</strong> one player after the other bans a faction, and everyone can see it. Admins can do it for someone who isn't there.</li>
            <li><strong>Own ban, in secret:</strong> everyone bans at the same time, and the result is shown at the end.</li>
        </ul>
        <p>With "No repeats" you can also leave out what was played in earlier games.</p>

        <h4>Can we change who sits at which table?</h4>
        <p>
            Yes, if "Let admins move players before it starts" is on. Admins tap "Move" next to a player and choose who swaps places with them, so all tables keep the same size. Each admin can lock in their own table, the organiser can lock in all of them. Voting and drafting start when every table is locked in.
        </p>

        <h4>What can the game tracker do?</h4>
        <p>
            Once the draft is done you can start the game right away: names, factions, seats and galactic events are already filled in. It keeps track of strategy cards, turns, phases, objectives, victory points, the speaker and how long everyone is thinking.<br />
            Everyone who has claimed their name can use it on their own phone, or one person does it for the whole table. Anything can be undone, and the log shows who entered what. If something usually isn't allowed you can do it anyway, because some cards break the rules.
        </p>

        <h4>What's your privacy policy?</h4>
        <p>
            As you can see, links are public to anyone who has them, so there's technically no guarantee to privacy. I'd say: be mindful of any information you enter as player names.<br />
            If you turn on notifications, your browser creates an address for them at its maker (like Google, Apple or Mozilla), which is saved with the draft. It's deleted when you turn them off, or together with the draft.<br />
            Other than that we collect no personal data from you.
        </p>

        <h4>How does claiming work?</h4>
        <p>
            Once you claim a player your browser will remember you for this draft, so you don't have to keep this tab open the whole time. <br />
            If you lose access to whatever browser/device you claimed your place on the admin can make picks for you.<br />
            Pretty much the same thing happens for admins though, so if both the admin and you lose access at the same time then you're pretty much boned.
        </p>

        <h4>Can players be admins as well?</h4>
        <p>
            Yes, whoever created the draft (the organiser) can choose them: either in the setup, or later with "Manage players" on the draft page. Any number of players can be an admin, but once you use this every table keeps at least one.<br />
            They can pick for others, undo picks, release names, change the player order and restart the game tracker, but only at their own table. Slices and factions are the same for all tables, so with several tables only the organiser can change those. Only the organiser can choose admins.<br />
            Being an admin belongs to the name, so whoever claims that name first is the admin. Admins should claim their name early, preferably with a password.
        </p>

        <h4>This thing is awesome!</h4>
        <p>
            Not really a question, but I appreciate the enthousiasm!<br />
            This website is based on (read: plagiarised entirely from) miltydraft.com, but extended to have a saved shareable links and saving draft over sessions/multiple users.<br />
            Also thanks to <a href="https://github.com/KeeganW/ti4">KeeganW</a> for the nicely structured data and tile images, and to Farthom for the additional security consultancy.<br /><br />
            I am not affiliated with Fantasy Flight or Twilight Imperium. Sorry if I'm doing something that's not allowed, copyright-wise.
        </p>

        <h4>This is thing is hot garbage! / It's missing feature X which I desperately need!</h4>
        <p>
            First of all: rude.<br />
            Second: Yes, there are a lot of problems with this, and stuff I haven't implemented, sure.<br />
            The code is on <a href="https://github.com/shenanigans-be/miltydraft" target="_blank">Github</a> if you want to report an issue or even contribute!.
        </p>

        <h4>Oh no, I did something wrong! How do I fix it?</h4>
        <p>
            You can ask the admin to Undo the last pick. The button for that is in the log (under "More").
        </p>
        </div>
    </div>
</div>
