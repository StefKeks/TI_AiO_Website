# D&D campaign journal

Campaign journals for our D&D groups, live at https://dnd.munich-board.games (formerly doip.munich-board.games).
The start page lets you choose a campaign; for now these are **Dragon of Icespire Peak** and **Curse of Strahd**.

## Access

Each campaign has two logins:

- **Player**: the player password, set by the DM under Settings. Players read and write the journal.
- **DM**: the first time someone opens *DM login* on a campaign, they choose the DM password; after that it is needed
  every time. The DM additionally can mark entries as *DM only* (hidden from players), move the in-game date,
  edit the calendar and campaign name, set the player password and download the full JSON backup.

These logins are temporary: they will be replaced by the Nextcloud account system, see [NOTES.md](NOTES.md).

## Inventories and D&D Beyond

The Inventories tab shows the campaign's shared **Party Inventory from D&D Beyond** as a read-only copy (synced by button,
and by itself when older than 15 minutes), plus storages (chest at base, bag of holding…) and every character's and
companion's inventory. The D&D Beyond campaign is taken from a character linked to D&D Beyond, or set by the DM in Settings.
This uses the same unofficial, unauthenticated character-service endpoints as the D&D Beyond sheet; they can change without notice.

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

This repo is for version history only, it does not deploy. After a change, upload the changed files to
subdomains/dnd in the hPanel file manager. Never overwrite or delete the data/ folder there.
