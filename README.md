# Miltydraft generator

[Visit the app here](https://milty.shenanigans.be/).

An expanded version of miltydraft.com, with saving/sharing drafts across sessions.

## Requirements: 
* make sure you have [docker](https://docs.docker.com/get-started/) installed

## Getting started

To install a local copy of this app you can clone it from the Git Repo: 

`git@github.com:shenanigans-be/miltydraft.git`

Then follow these steps:

1. Add `127.0.0.1 milty.localhost` to your `/etc/hosts` file. This first step is optional though. You can use
   127.0.0.1 directly as well.
2. Run `docker compose up -d --build`. This will first build the image, then start all services.
3. Run `docker compose exec app composer install`. This will install all php dependencies.
4. Create a `.env` file. See `.env.example` for details.
5. Go to [https://milty.localhost](https://milty.localhost) in your browser (or http://localhost if you don't want to go through the hassle of trusting the certificate, see below)

Note: ports 80 and 443 need to be free. If you run another web server locally (e.g. a Homebrew Caddy), stop it first.

### Trusting the local certificate

Your browser will warn about an untrusted certificate on https://milty.localhost, because Caddy signs it with its own local certificate authority.
You only need to trust that authority once: it's stored in the `caddy-data` Docker volume, so it survives rebuilds.

1. Copy the root certificate out of the container:

   `docker compose exec app cat /data/caddy/pki/authorities/local/root.crt > caddy-cert.crt`

2. Trust it:
   * **macOS**: `sudo security add-trusted-cert -d -r trustRoot -k /Library/Keychains/System.keychain caddy-cert.crt`
     (or double-click `caddy-cert.crt`, add it to the System keychain and set it to "Always Trust")
   * **Other systems**: import `caddy-cert.crt` into your OS or browser's trusted root certificates.
3. Restart your browser. Firefox uses its own certificate store: either set `security.enterprise_roots.enabled` to `true` in `about:config`, or import the certificate under Settings → Privacy & Security → Certificates.

If you ever remove the volume (e.g. `docker compose down -v`), a new certificate authority is generated and you'll need to repeat these steps.

### Libraries and Dependencies

Frontend runs on vanilla JS/jQuery (I'm aware jQuery is a bit of a blast from the past at this point; sue me and/or change it and PR me if you want) and the Back-end is vanilla PHP.
As such there's no build-system, or compiling required except for the steps described above.

To make this app as lean and mean (and easy to understand for anyone) as possible, external dependencies, both in the front- and backend should be kept to an absolute minimum.

### Understanding the App flow

1. Players come in on index.php and choose their options. 
2. A JSON config file is created (either locally or remotely, depending on .env settings) with a unique ID
3. That Draft ID is also the Draft URL: APP_URL/d/{draft-id} (URL rewriting is done via Caddy locally)
4. Players (or the Admin) make draft choices, which updates the draft json file (with very loose security, since we're assuming a very low amount of bad actors)

### Downloads

The tab is `templates/downloads.php`. It only links to the PDFs of the publishers and to the pages of the 3D models, so check these links now and then. Don't add files of others here, also not changed versions, unless their licence allows it.

### Translations

The site is written in English, and visitors can switch to German with the flags at the top. Their choice is saved in a cookie (see `app/Http/Language.php`).

* Texts are looked up with `t('English text')`, both in PHP and in JavaScript. Values go where it says `%s`: `t('Round %s started', $round)`.
* The translations are in `data/de`: `names.json`, `cards.json` and `factions.json` for the game, `interface.json` for pages and `scripts.json` for JavaScript. The English text is the key. If it isn't in there, visitors see the English text.
* If a word has two meanings, add a note behind a line: `t('Warfare|color')`. The note is never shown.
* Long texts are templates of their own: `templates/rules-game.de.php`, `templates/rules-credits.de.php` and `templates/faq.de.php`. Change them together with the English ones.
* Data, drafts and games are always saved in English, so everyone at a table can use their own language.
* Not translated: the overview of an event, the history, notifications and error messages of the draft.

When you change or add an English text, `LanguageTest` tells you which translations are missing.

Names of German components are the official ones, as far as we could find them. Others are still in English. The descriptions are our own words and not the text on the cards.
