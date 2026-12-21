# Notes

## Planned: Nextcloud login instead of our own passwords

This site will later be connected to our existing Nextcloud project, which already has an account system.
When that happens, the Nextcloud login replaces both of our own logins:

- the **DM login** (DM password per campaign, chosen at the first DM login), and
- the **player access** to the journals (player password per campaign, set by the DM).

### What exists today (to be replaced)

- `api.php`, the block marked `// ---- identity ----`: `current_user($cid, $store)` returns
  `['id' => …, 'name' => …, 'role' => 'dm'|'player']` or `null`. All other code only uses that array:
  `role` for permissions, `id` for owning private entries, `name` for `createdBy` / `updatedBy`.
  **This is the one function to swap.**
- Local accounts: `config.users` in each campaign's store (`id => {name, hash, createdAt}`), the DM as the fixed id
  `dm` with `config.dmHash`, and `config.playerHash` (the campaign password that lets players make an account).
- Actions `dm_setup`, `login`, `register`, `logout`, `change_password`, `set_player_password`,
  `reset_player_password` and `remove_player`. These go away (or stay only as a fallback).
- Front end (`index.html`): `viewLogin()`, the Account section in `viewSettings()` and the password and Players
  sections in `dmSettings()`.

### What stays as it is

- Visibility per entry, in the `// ---- who sees which entry ----` block: `access` is `all`, `dm`, `owner`
  or `owner_dm`, and `owner` holds the user id of whoever owns a private entry. `can_see($item, $user)` decides.
  None of this depends on how someone logged in.
- The same rules cover what is inside an entry: `present_item()` drops a statblock players may not see (DM only
  until `statblockPublic`), and journal notes (`log`) are filtered note by note with `can_see()`. `wanted_access()`
  turns a player's "DM only" into "me + DM" and the DM's "me + DM" into "only me".
- Combat: `combat_present()` and `combat_can_edit()` decide only by `role` (DM or not): players may change party
  combatants, the DM everything; enemies are hidden from players until their first turn and never show AC or HP.
  With Nextcloud the DM is whoever has the DM role in that campaign; nothing else changes.

### What the Nextcloud version needs

- Find out how the Nextcloud project shares the login: OAuth2/OpenID Connect (Nextcloud has an OAuth2 server
  and an OIDC app), or a session/token we can check from PHP.
- Map Nextcloud users to roles per campaign. Probably Nextcloud **groups**, for example `dnd-doip-players` and
  `dnd-doip-dm`, so adding someone to a campaign happens in Nextcloud, not here. The DM then is a normal user id
  instead of `dm`.
- `current_user()` returns the Nextcloud user id as `id` and the display name as `name`.
- One-time migration: rewrite each entry's `owner` from the local id (`config.users` keys, and `dm`) to the
  Nextcloud user id, then drop `config.users`, `playerHash` and `dmHash`.
- Keep the store format as it is otherwise. The Markdown export is already laid out for a Nextcloud folder or
  Collective (private entries carry `visibility:` in their front-matter).

## Campaigns

Campaigns are listed in `CAMPAIGNS` at the top of `api.php` (id, name, tagline, default calendar, accent colour).
Adding one there makes it appear on the start page; its data folder is created on the first save.
