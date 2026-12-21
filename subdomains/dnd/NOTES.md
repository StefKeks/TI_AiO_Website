# Notes

## Planned: Nextcloud login instead of our own passwords

This site will later be connected to our existing Nextcloud project, which already has an account system.
When that happens, the Nextcloud login replaces both of our own logins:

- the **DM login** (DM password per campaign, chosen at the first DM login), and
- the **player access** to the journals (player password per campaign, set by the DM).

### What exists today (to be replaced)

- `api.php`, the block marked `// ---- auth ----`: `current_role($cid, $store)` decides who someone is and returns
  `'dm'`, `'player'` or `null`. All other code only asks for that role, so this is the one function to swap.
- Actions `dm_setup`, `login`, `logout`, `set_player_password` and `change_dm_password`, plus the
  `playerHash` / `dmHash` fields in each campaign's `config`. These go away (or stay only as a fallback).
- Front end (`index.html`): `viewLogin()` and the password sections in Settings (`dmSettings()`).

### What the Nextcloud version needs

- Find out how the Nextcloud project shares the login: OAuth2/OpenID Connect (Nextcloud has an OAuth2 server
  and an OIDC app), or a session/token we can check from PHP.
- Map Nextcloud users to roles per campaign. Probably Nextcloud **groups**, for example `dnd-doip-players` and
  `dnd-doip-dm`, so adding someone to a campaign happens in Nextcloud, not here.
- `updatedBy` / `createdBy` on entries should then come from the Nextcloud user name instead of the
  free-text "your name on this device" field.
- Keep the store format as it is; only who-is-who changes. The Markdown export is already laid out for a
  Nextcloud folder or Collective.

## Campaigns

Campaigns are listed in `CAMPAIGNS` at the top of `api.php` (id, name, tagline, default calendar, accent colour).
Adding one there makes it appear on the start page; its data folder is created on the first save.
