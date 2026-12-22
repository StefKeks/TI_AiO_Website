# D&D campaign journal

Campaign journals for our D&D groups, live at https://dnd.munich-board.games (formerly doip.munich-board.games).
The start page lets you choose a campaign; for now these are **Dragon of Icespire Peak** and **Curse of Strahd**.

## Access

Each campaign has its own logins:

- **Players** have their own account (name + password). They make it once under *New player* on the login page,
  using the **campaign password** that the DM sets under Settings. The DM can give a player a new password or
  remove an account under Settings → Players.
- **DM**: the first time someone opens *DM login* on a campaign, they choose the DM password; after that it is needed
  every time. The DM additionally can move the in-game date, edit the calendar and campaign name, set the campaign
  password, manage player accounts and download the JSON backup.

Every entry has a **visibility**: *Everyone*, *Only me* (personal notes), *Me and the DM* (players), or *DM only* (DM).
Only whoever made an entry private can change that again or delete it. The DM's JSON backup holds everything the DM
can see; players' *only me* entries stay out of it (the server's daily backups in data/ still hold them).

**Editing together**: if two people change the same entry, the second save is merged with the first; where both changed the
same text, the page shows both versions and nothing is saved until someone decides. Journal notes can be added to every kind
of entry, also at the same time. **Deleted entries** go to the trash (Settings → Trash) and can be restored.
A login lasts 60 days from the last visit.

These logins are temporary: the journal will become a module of TableTopPlatform, which has its own accounts, see [NOTES.md](NOTES.md).

**New since your last visit** on the overview lists what others added, changed or revealed; a visit ends after 3 hours away.
**✎ Quick note** (every page, also during a fight) saves to a session, the entry you are on, or a new note.
**Links**: typing `[[` in a text suggests entries. Renaming an entry updates links to it, except where that would show
players the new name of a hidden entry.

## For the DM

- **🎬 DM screen**: party values, pinned entries with their statblocks, the last session, the place the party is at with its
  NPCs and quests, open quests, saved encounters, hidden entries to reveal, and what is coming up in the calendar.
- **🌐 Reveal** on an entry, statblock or DM-only note shows it to everyone; players with the journal open get a message.
- **👁 View as player** shows the journal without anything hidden, read-only.
- **Saved encounters** in the encounter calculator and the combat setup.
- **🏁 Fight summary** after a fight: edit it and save it to a session. Enemies the players never saw are left out.

## Inventories and D&D Beyond

The Inventories tab shows the campaign's shared **Party Inventory from D&D Beyond** as a read-only copy (synced by button,
and by itself when older than 15 minutes), and any items entered in this journal.
Adding and editing items here is **off by default**, because D&D Beyond does that; the DM can switch it on under Settings
→ Inventories (storages like a chest at base, and an inventory for every character, companion and pet). Switched off,
existing items stay readable and the API refuses changes. The D&D Beyond campaign is taken from a character linked to D&D Beyond, or set by the DM in Settings.
This uses the same unofficial, unauthenticated character-service endpoints as the D&D Beyond sheet; they can change without notice.

## NPCs, statblocks and combat

- **NPCs**: filters for location, affiliation, attitude, status, party and visibility; a 🎲 generator; journal notes on
  every NPC, companion, pet and character, each with its own visibility. The DM can publish an entry or keep it DM only.
- **Statblocks** for NPCs, companions and pets: editor with live preview, SRD 5.1 templates (CC-BY-4.0), import of
  Tetra-cube's "Save Statblock" `.monster` files. DM only until the DM publishes it.
- **Pets & vehicles** (horses, mules, a cart…) on the Party page, with inventory, statblock and notes.
- **⚔️ Combat**: the DM starts a fight with party members and enemies. Players type their own initiative; the DM rolls
  for the enemies. One table shows initiative, AC, HP, saving throws, passive Perception and tracked effects. Players
  and the DM press *End turn* (the DM ends enemy turns). Effects such as Haste or Bladesong are typed in freely, with an
  optional number of rounds that counts down at the start of that creature's turn. Enemies stay hidden from players
  until their first turn, and players only see whether they are unhurt, hurt, bloodied or down. The page refreshes
  every 2 seconds. AC, HP and saves come from the character's fields, else D&D Beyond (approximate), else its statblock.
- **🧮 Encounter calculator** (DM): 2024 rules / SRD 5.2. Each character adds the Low / Moderate / High XP budget for
  their level; the monsters' XP is summed without multipliers. "Start combat with these" takes the enemies over.

## Rules lookup

📖 Rules (or Ctrl+K) opens on every page, also during a fight: conditions, rules, spells, feats, classes, species, magic
items, equipment and monsters, with filters for spell level and class, CR and rarity.

- **In full on the site:** the SRD 5.2.1 (CC-BY-4.0), in `srd.json`. Nothing else belongs in that file.
- **Books you own:** only names with links to D&D Beyond (DM: Settings → Names from D&D Beyond). Copy a book's table of
  contents there and paste it; the page keeps names and links and drops the text. Players read the pages on D&D Beyond
  through content sharing. The list is in `data/refs.php`, for all campaigns.
- **House rules:** any journal entry with the tag `rule`.
- Conditions in the fight, in statblocks and in rule texts are links. In notes: `[[rule:Grappled]]` or
  `[[rule:Fireball|the spell]]`.
- Monsters: the DM can add them to an encounter or save one as a hidden NPC. Players only find Beasts. That is to avoid
  spoilers, not a secret: `srd.json` is a public file.
- Rebuild `srd.json`: see the top of `.github/scripts/build-dnd-rules.py`.

This work includes material from the System Reference Document 5.2.1 (“SRD 5.2.1”) by Wizards of the Coast LLC, available
at https://www.dndbeyond.com/srd. The SRD 5.2.1 is licensed under the Creative Commons Attribution 4.0 International
License, available at https://creativecommons.org/licenses/by/4.0/legalcode.

## Files

**index.html** is the whole front end on one page. **api.php** is a small JSON API; the campaign list is the
`CAMPAIGNS` constant at its top. **.htaccess** blocks web access to data/.

Each campaign keeps its data in `data/campaigns/<id>/store.php` (with 14 daily backups next to it,
each taken before that day's first change). The data/ folder
is on the server only and is not in this repo. Back it up with the JSON export under Settings (DM only).

## Moving the old DoIP data

The old single-campaign site kept its data in `subdomains/doip/data/` on the server. Copy that whole folder to
`subdomains/dnd/data/` (hPanel file manager: copy, not move, so the old folder stays as a backup).

The first request after that moves `data/store.php` to `data/campaigns/doip/store.php`
and renames the old file to `data/store.legacy.php`. The old group password becomes the DoIP **player** password,
so players log in as before (once, because the login cookie changed). Right after the upload, open DoIP,
click *DM login* and set the DM password, before anyone else does.

## Updating the site

Pushing changes under subdomains/dnd/ to **main** deploys them by FTP (.github/workflows/deploy-dnd.yml), after
.github/scripts/dnd-smoke-test.sh has passed: PHP/JS syntax plus a walk-through of logins, accounts and visibility
against a throwaway copy. On other branches only the test runs. The deploy never touches the data/ folder on
the server, and nothing outside subdomains/dnd/ is uploaded.
