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

These logins are temporary: they will be replaced by the Nextcloud account system, see [NOTES.md](NOTES.md).

## Inventories and D&D Beyond

The Inventories tab shows the campaign's shared **Party Inventory from D&D Beyond** as a read-only copy (synced by button,
and by itself when older than 15 minutes), plus storages (chest at base, bag of holding…) and every character's and
companion's inventory. The D&D Beyond campaign is taken from a character linked to D&D Beyond, or set by the DM in Settings.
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
  every 3 seconds. AC, HP and saves come from the character's fields, else D&D Beyond (approximate), else its statblock.
- **🧮 Encounter calculator** (DM): 2024 rules / SRD 5.2. Each character adds the Low / Moderate / High XP budget for
  their level; the monsters' XP is summed without multipliers. "Start combat with these" takes the enemies over.

## Files

**index.html** is the whole front end on one page. **api.php** is a small JSON API; the campaign list is the
`CAMPAIGNS` constant at its top. **.htaccess** blocks web access to data/.

Each campaign keeps its data in `data/campaigns/<id>/store.php` (with 14 daily backups next to it). The data/ folder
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
against a throwaway data folder. On other branches only the test runs. The deploy never touches the data/ folder on
the server, and nothing outside subdomains/dnd/ is uploaded.
