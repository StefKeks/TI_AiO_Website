# Notes

## Planned: a module of TableTopPlatform

The journal will move into [TableTopPlatform](https://github.com/IjonTichiy/TableTopPlatform) as a game module, next to
`ti4` and `swn`. That is a Next.js / PostgreSQL application with its own accounts (optionally with a Nextcloud login), so
this PHP site does **not** get a Nextcloud login of its own. The rules for modules are in its `platform/SPIELMODULE.md`.

Decided:

- The interface may be in English.
- "Only me" notes stay private, also from the DM (in `swn` the game master sees everything).
- The D&D Beyond copy stays optional; it needs the internet.

### What moves, what is rewritten

- **Rewritten**: `index.html` (React pages) and the storage (tables with the prefix `dnd_`). The platform allows no standalone
  HTML pages, and nothing may be loaded from other servers: portraits have to be uploaded instead of linked.
- **Dropped**: everything under `// ---- identity ----` in `api.php`, the account actions and the login pages. The platform
  says who someone is; a table made with `resourceMemberTable` holds who is DM or player in a campaign.
- **Carried over as logic**: visibility (`can_see()`, `apply_access()`, `wanted_access()`, `present_item()`), combat
  (`combat_*()`), the calendar maths, statblocks with the Tetra-cube import, the XP budgets, the NPC generator, and `merge3()`.
  None of it depends on how someone logged in, only on `role` and `id`.

### One-time import

It has to read the server's `data/campaigns/<id>/store.php`: the JSON backup leaves out players' "only me" entries.

- Match every local account (`config.users`, and the fixed id `dm`) to a platform account.
- Rewrite `owner` in entries (`items`), in their journal notes (`log`) and in the `trash`. `createdBy`, `updatedBy` and `by`
  are only names and can stay.
- "Your character" is matched by the Player field and the login name today; store the account's id instead.

- Also in the store, all DM-only except `visits`: `encounters` (saved encounters), `fights` (summaries not saved yet),
  `dmScreen` (pins and current place), `visits` (last visit per user id). `reveals` holds messages of the last hour and can go.

### Rules worth keeping when it is rewritten

- Renaming an entry changes links to it, but never in a text that someone reads who can't see the entry (`relink()`).
- A fight summary marks enemies the players never saw, and leaves them out of the text.
- "View as player" is worked out on the server, with the same rules as for a real player.

## Campaigns

Campaigns are listed in `CAMPAIGNS` at the top of `api.php` (id, name, tagline, default calendar, accent colour).
Adding one there makes it appear on the start page; its data folder is created on the first save.
