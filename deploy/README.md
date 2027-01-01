# Deploying sisi.news (what was actually done, and how to repeat it)

This is the operational truth for the GoDaddy cPanel account `wxr46gn9f7ld@92.205.88.46`. It supersedes
`docs/DEPLOYMENT.md` wherever the two differ (that file was written before the host was touched).

## Where things live on the server

| Path | What |
|---|---|
| `~/sisi.news/` | the application (outside any web root). Document root of the domain is `~/sisi.news/public` |
| `~/sisi.news/.env` | secrets, mode 600, written once by `remote-first-env.sh`; never overwritten by a deploy |
| `~/sisi.news/storage/app/public/` | uploaded and imported pictures (a deploy never touches `storage/`) |
| `~/sisi.news/storage/app/force-https` | flag file: while it exists `public/.htaccess` redirects http to https and `www` to the bare domain |
| `~/sisi.news-uploads/` | the last three release tarballs (rollback) |
| `~/sisi.news-private/db.env` | the database password generated ON the server |
| `~/sisi.news-backups/` | nightly backup (`deploy/backup.sh`, cron 17:41 server time = 03:41 Cairo), 14-day retention, `backup.log`: `sisi-db-<TS>.sql.gz` + `pics-<TS>/public/` (hard-linked daily copies of `storage/app/public`) |
| database `sisinews_prod`, user `sisinews_app` | privileges on that one database only |

## The scripts (run from Git Bash in the project folder)

1. `deploy/build-release.sh <out-dir>` builds assets and a production-only `vendor/` HERE (the host has no Node and little CPU)
   and refuses to pack a release that contains secrets, dev packages or machine-local files.
2. `scp` the tarball to `~/sisi.news-uploads/`, compare `sha256sum` both sides.
3. `ssh host 'bash -s -- <tarball-name>' < deploy/remote-install.sh` unpacks, syncs (keeping `.env`, `storage/`, `public/storage`),
   runs `migrate --force`, `db:seed --force` (the six sections, the trust pages (five, plus Contact from the AdSense update) and Egypt's 27 governorates for the Live
   page; pages are created only when missing, sections only into an empty table, governorates are updated in place by slug),
   `storage:link`, `optimize`. Safe to run again for every update.
4. First install only: `remote-first-env.sh https://sisi.news` (before the second run of step 3), then
   `php artisan sisi:create-admin <email> --name="..."` and `php artisan sisi:seed-launch-content --admin=<email>` (`--dry-run` first).
5. `deploy/remote-cron.sh` appends the backup job to the crontab WITHOUT touching the existing line (it verifies that).
6. `deploy/go-live.sh` switches https on only after a valid certificate answers (`--check` reports readiness only).
7. Style-only change (CSS/JS under `resources/`, nothing in PHP, Blade, `lang/` or migrations): a full release takes ~15 min
   on this connection, so ship only the built files. `npm run build`, then diff the server's `public/build/manifest.json`
   against the local one: every differing line must be an asset filename. Upload the new `public/build/assets/*` files
   first, the manifest as `manifest.json.new` second, compare `sha256sum` both sides, then on the server
   `cp -p manifest.json manifest.json.prev && mv manifest.json.new manifest.json` (the swap is atomic; pages read the
   manifest per request, and old asset files are left in place so a page rendered a second earlier still loads).
   The working tree keeps the change, so the next full release carries it. First used 2026-10-18 for the masthead restyle.
8. Small update (Blade templates and/or CSS/JS; nothing under `app/`, `config/`, `routes/`, `lang/`, `composer.*` or
   migrations): `deploy/remote-small-update.sh`, ~2 minutes instead of ~15. Commit first, `npm run build`, then pack ONLY
   the changed files at their project paths plus the new `public/build/assets/*` files and `public/build/manifest.json`,
   with a `SHA256SUMS` file (`sha256sum <files> > SHA256SUMS`), into `<name>.tgz`; `scp` it to `~/sisi.news-uploads/`;
   `ssh host 'bash -s -- <name>' < deploy/remote-small-update.sh`. It refuses to change anything if a checksum fails,
   saves every file it replaces to `~/sisi.news-uploads/<name>-prev/`, puts new assets in place before the manifest
   switch, renames each template into place, and recompiles the template cache (`view:clear` + `view:cache`).
   Before packing, compare the server's copies of the files you replace with the last deployed commit
   (`sha256sum` both sides) so nothing unexpected is overwritten. First used 2026-10-18 for the share-bar icons.

## Hard-won lessons (all happened on 2026-10-12/13)

- **Never probe the live host from outside with scanner-like requests** (`/.env`, `/.git/config`, ...). The host's security layer
  treats it as an attack and blocked SSH from this machine for about an hour, twice. Test private paths on a local Apache
  instead (Laragon has one) and keep SSH connections few.
- **Loopback tests on the server are meaningless.** `curl http://127.0.0.1` inside CageFS reaches a stub that answers 404 for every
  site. Test through the public address (`curl --resolve host:443:92.205.88.46 https://host/...`) from outside.
- **Never put `Require all denied` in `~/sisi.news/.htaccess`.** Apache merges a parent folder's access rules into the document root
  below it and the whole site goes offline. The root `.htaccess` that ships in the release only refuses files OUTSIDE `public/`
  (it protects against a mistaken document root, where cPanel's form pre-fills `sisi.news` instead of `sisi.news/public`).
- **cPanel's "Create A New Domain" also updates DNS and AutoSSL by itself** for a domain whose DNS is at GoDaddy: `sisi.news`
  pointed at the server and got a Let's Encrypt certificate within hours, with no GoDaddy action. Local resolvers keep the old
  answer until its TTL expires, so a machine can keep seeing the old site for a while.
- **The preview subdomain `newspreview.silka-group.com` has no DNS and is meant to be removed** (cPanel Domains > Manage > Remove
  Domain; cPanel states it does not delete the document root, which is the real site's `public/` folder).
- **A `.env` backup beside a live Laravel app is a leak** unless the web server blocks it by name pattern. Keep backups out of the web folder.
- **Filament's assets are generated, not in git** (`public/css|js|fonts/filament`). On 2026-10-21 two releases built from a
  clean `git worktree` lacked them and the install's `rsync --delete` removed them: the panel lost all styling and scripts
  for about 30 minutes. `remote-install.sh` now runs `php artisan filament:assets` on every install. After any deploy,
  check one panel asset answers 200 (`curl --resolve sisi.news:443:92.205.88.46 -o /dev/null -w '%{http_code}'
  https://sisi.news/css/filament/filament/app.css`).
- The admin password is generated on the server and shown once; to reset it: `php artisan sisi:create-admin <email> --reset-password`.

## After deploying the sections + live-broadcasts update (2026-10-13)

1. Before the deploy (at the latest before the first Go live): add the "Live video" section to the privacy page in both
   languages. `db:seed` never changes an existing page, so this is a one-off. It writes to the live database, so only with
   the owner's go-ahead. Report first, then write (it works on the old code too, and changes nothing a second time):
   `ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && DRY_RUN=1 php' < deploy/one-off/2026-10-13-privacy-live-embeds.php`, then
   the same command without `DRY_RUN=1`. Every printed line must end in "Saved." or "Nothing to change."; a "CHECK BY HAND"
   line means the page was edited in a way the script does not recognise: paste the text from `database/pages/pages.json`
   by hand in the panel (Pages > Privacy policy, both language tabs). `pages.json` already carries it for fresh installs.
2. Sections: from this update `CategorySeeder` only seeds an empty table, so this and every later deploy leaves the
   sections' names and slugs as the panel has them. Nothing to check.
3. Deploy as usual (step 3). A few `Table '...live_streams' doesn't exist` lines may appear in `storage/logs/laravel.log`
   from the seconds between the code sync and `migrate`, and `/ar/live` can answer 500 in those seconds. They are expected.
4. Check: `/ar/live` and `/en/live` answer 200 and show 27 governorate chips; every page's menu has the Live link
   (مباشر / Live); `curl -sI https://sisi.news/ar/live` shows `frame-src https://www.youtube-nocookie.com https://player.vimeo.com`
   and `/ar` shows no `frame-src`; `/sitemap.xml` lists both Live pages; `/en/page/privacy` has the "Live video" section; in the
   panel, **Broadcasts** appears under Newsroom and Team shows the editor role as "Editor-in-chief".
5. Sections: nothing to assign today (the only journalist is the inactive, hidden desk@sisi.news byline). Every journalist
   created from now on needs at least one section in Team, or they cannot start a story.
6. Before the first real broadcast, try its link on a local copy, or press Go live only once the stream is really running
   and check that it plays on a phone and on a computer.

## After deploying the masthead-credits update (2026-10-18)

1. Deploy as usual (step 3). Its `migrate` creates the `site_settings` table. In the seconds between the code sync and
   `migrate`, pages render without the credits (they do not fail) and `storage/logs/laravel.log` may show
   `Table '...site_settings' doesn't exist` lines. They are expected.
2. Then, with the owner's go-ahead, fill in the two Arabic names (report first, then write; it never overwrites a name an
   admin has typed in the panel and changes nothing a second time):
   `ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && DRY_RUN=1 php' < deploy/one-off/2026-10-18-masthead.php`, then the
   same command without `DRY_RUN=1`. Each line ends in "Saved." or "left as it is."; a "CHECK BY HAND" line means the
   table is missing (the deploy's `migrate` did not run). Done on the live site 2026-10-18: Arabic names first, the English
   spellings (Taghreed Refaay, Nagy Abu Moghanem) by a second run the same day.
3. Check: `/ar` shows "رئيس مجلس الإدارة: تغريد رفاعي" and "رئيس التحرير: ناجي أبو مغنم" beside the logo, roles in crimson and
   names in bold ink (on a phone, two centred lines under the logo row), and in the footer's bottom bar. `/en` shows the English names the same way. Admins change any of the four
   names in the panel (Site > Site settings, admins only).

## Automatic English edition (2026-11-22)

Every Arabic story that goes live gets an English version published with it (same article, same publication time), made
by Google Gemini with the key the Silka ERP already uses. Code: `app/Translation/`, decisions in the `EnglishEdition` docblock.

- `.env`: `GEMINI_API_KEY=<key>` (and optionally `TRANSLATOR_MODEL`, default `gemini-flash-latest`). Without the key the
  feature is off and publishing works as before. After editing `.env`: `php artisan config:cache`.
  Live since 2026-11-22 with `TRANSLATOR_MODEL=gemini-2.5-flash` (flash-lite was tried for an hour, then dropped): on deploy day
  `gemini-flash-latest` answered only HTTP 503 ("high demand"), `gemini-2.5-pro` is closed to new users, and the key is on
  Google's FREE tier: 20 requests per day per model (`GenerateRequestsPerDayPerProjectPerModel-FreeTier=20`), reset at
  midnight Pacific (10:00 Cairo). That cannot keep up with the site; enabling billing on the key's Google project lifts it. The key line was copied server-side from
  `~/erp-app/.env` (the `.env` before it is kept at `~/sisi.news-private/env.before-gemini-20261122`).
- The translation runs right after the editor's "publish" response; a failure is only logged (`storage/logs`) and the
  Arabic stays live. The catch-up command fills the gaps, newest first, and also does the back catalogue:
  `php artisan sisi:translate-english --limit=5` (`--dry-run` lists what is missing).
- Cron (installed 2026-11-22, appended without touching other lines; previous crontab kept in `~/sisi.news-backups/`).
  Owner's decision: new stories only, the back catalogue stays Arabic-only:
  `*/5 * * * * cd /home/wxr46gn9f7ld/sisi.news && /usr/bin/flock -n .../storage/translate.lock /usr/local/bin/php artisan sisi:translate-english --hours=24 --limit=5 --pause=3 >> storage/logs/translate.log 2>&1`
  It stops at the first HTTP 429 and carries on at the next run.
- The audit trail shows the "Auto-translation" account (`auto-translate@sisi.news`): created on first use, hidden from
  the Team area, refused at the login. An English text a person edits is never overwritten again.

## Writer pages and the latest-news fix (2026-11-26)

Full release `sisi-news-20261126-133957.tgz` (previous: `sisi-news-20261122-083506.tgz`, kept in `~/sisi.news-uploads/`
for rollback; backup `sisi-db-20261126-0446.sql.gz` taken just before). Asked by Mona (Silka team):
- `/{locale}/writer/{id}-{name}`: every byline links to the writer's stories. The Auto-translation account gets no page.
  A writer whose Team record has no Latin name shows the Arabic name on the English site too (fill the name in Team).
- Home "latest news" is now the 10 newest stories. Before, it skipped the 9 already in the slider and the strip.
- Before installing, the server's code was compared with the last deployed commit: only line endings differed.

## Breaking bar, top event, tag pages, read counts, social icons (2026-12-02)

Full release `sisi-news-20261202-214556.tgz` (previous full release: `sisi-news-20261126-133957.tgz`, kept in
`~/sisi.news-uploads/`; the masthead label change of 2026-11-30 was a small update on top of it, so a rollback to that
tarball also needs `masthead-20261130-065505-prev` re-applied by hand or the masthead commit redeployed). Backup
`sisi-db-20261202-1309.sql.gz` taken just before. Before installing, the server's code matched commit e0e99b2.
- Migration `add_view_count_to_article_translations` added the running read total and filled it from
  `article_daily_views` (83,042 reads on 2,253 versions, equal to the daily rows).
- `deploy/one-off/2026-12-02-social-links.php` set Facebook (facebook.com/si.news) and Instagram
  (instagram.com/si_si_news) on the owner's go-ahead; the other networks stay empty until an admin fills them in Site settings.
- Breaking flags set before this release have no end time and no longer show; the panel now always asks for a duration.
- Checked on live: `/ar`, `/en`, a story page, a tag page and `css/filament/filament/app.css` answer 200; read counts show;
  no breaking bar while nothing is flagged; both social icons show in the footer and the top bar of `/ar` and `/en`.

## Story editor: tables, picture captions and crop, keywords, story list with in-row quick edit (2026-12-03)

Full release `sisi-news-20261203-065958.tgz` (previous: `sisi-news-20261202-214556.tgz`, kept in `~/sisi.news-uploads/`).
Backup `sisi-db-20261202-2203.sql.gz` (server time) taken just before; that run's pictures archive failed at `tar` (a file
changed while it was read) and its partial `.tmp` was removed. The deploy does not touch `storage/`, and the 17:41
pictures backup of the same day exists. An older partial `.sisi-files-20261128-1741.tgz.tmp` (470 MB) is still there.
Before installing, the server's code matched commit 68ded73. No migration.
- Tables survive the sanitizer; a picture's caption (its alt text) prints under it on the story page.
- Pictures: crop with ratio presets, shrunk in the browser to 2400 px, up to 10 MB; HEIC accepted only from an iPhone itself.
- Keywords: one type-ahead box plus suggestion chips. Story list: views (from `view_count`), filters, and a WordPress-like
  quick edit that opens inside the row (reviewers only, moves through EditorialWorkflow).
- Tables lost before this release cannot be restored (the old sanitizer removed them on save).
- Checked on live: `/ar`, `/en`, a story page, `/admin/login` and `css/filament/filament/app.css` answer 200.

## AdSense readiness and ad slots (live 2026-12-03)

Why: since 2026-11-16 (patched on the server, recorded in commit 1d0364e) every page carried the AdSense loader for
`ca-pub-6879600053373131` and `public/ads.txt` declared that id, but the live CSP (`script-src 'self'` + nonce) made
browsers drop the loader, so no ad and no consent message could ever render; and the privacy and about pages said
"no advertising". The local branch `fix/adsense-csp` (d34bf82, never deployed) tried a host allow-list on every page;
Google supports only a nonce + `'strict-dynamic'` policy for AdSense (support.google.com/adsense/answer/16283098), so
it was redone, not merged.

What the release changes (full release, step 3: PHP, config, routes, views, `lang/`; **no migration**):
- `App\Support\Ads`: publisher id from Site settings, else `ADSENSE_PUBLISHER_ID`, else the id above (config/site.php),
  so the deploy keeps the same account. `ADSENSE_PUBLISHER_ID=` (empty) in `.env` switches AdSense off.
- The loader is printed (with the CSP nonce) only on pages with content that opt in: the home page with stories, a
  published story, a section with stories, a writer page. Never on search, tag, live, static, error, unsubscribe or
  staff-preview pages. Only those responses get the AdSense policy (`SecurityHeaders::ADSENSE_SOURCES`):
  `'strict-dynamic' 'unsafe-eval' https:` in script-src, Google's ad/consent frames in frame-src, its reporting hosts in
  connect-src, and style-src `'unsafe-inline'` instead of the nonce. Every other page keeps the strict policy.
- `/ads.txt` is now a route (`google.com, pub-…, DIRECT, f08c47fec0942fa0`; 404 without an id). The static
  `public/ads.txt` is gone from the release, so the install's `rsync --delete` removes the server copy.
- Ad slots, all OFF by default (Site > Site settings > Advertising, admins): home page between the latest news and the
  sections, inside a story after paragraph N (default 3, only if another paragraph follows), after a story, and the
  sidebar of the home and story pages. Each is off / an AdSense ad unit id / a house banner (picture uploaded to
  `storage/app/public/ads/`, link, alt text). Always labelled "إعلان" / "Advertisement"; space reserved; an unfilled
  AdSense unit hides itself.
- `db:seed` creates a new Contact page (`/ar/page/contact`, in the footer) because its slug is new.

After deploying:
1. Check (through the public address): `curl -s https://sisi.news/ads.txt` prints the one line;
   `curl -sI https://sisi.news/ar` shows `'strict-dynamic'` in the CSP and `curl -sI 'https://sisi.news/ar/search?q=x'`
   does not; `/ar/page/contact` answers 200; `css/filament/filament/app.css` answers 200.
2. `.env` must have `SITE_CONTACT_EMAIL` (the Contact, About and Privacy pages print it; without it they say "the
   editorial team" and give AdSense reviewers no way to reach the site). Then `php artisan config:cache`.
3. With the owner's approval of the wording (it is in `deploy/one-off/2026-12-03-adsense-pages.php` and already in
   `database/pages/pages.json`): `ssh wxr46gn9f7ld@92.205.88.46 'cd ~/sisi.news && DRY_RUN=1 php' < deploy/one-off/2026-12-03-adsense-pages.php`,
   then without `DRY_RUN=1`. It adds an "Advertising" section to the privacy page (Google's cookie disclosure and the
   opt-out links) and updates three privacy sentences and two about bullets that said "no advertising". Every line must
   end in "Saved." or "Nothing to change."; a "CHECK BY HAND" line means that text was edited in the panel: paste it from
   `pages.json` by hand (Pages, both language tabs). Do this BEFORE any ad shows.
4. Owner, in the AdSense account (no code needed): Sites > sisi.news > request review once steps 1-3 are live;
   Privacy & messaging > create and publish the European regulations message (Google's certified CMP, required for
   personalised ads to EEA/UK/Swiss visitors; it is served by the same loader and the CSP already allows it), and the
   US state regulations message if wanted; decide on Auto ads; create display ad units and paste their ids into the slots.

Rollback: code as usual (step 3 with the previous tarball; it brings back the static `public/ads.txt`). Slots can be
switched off in the panel at any time; to drop AdSense entirely set `ADSENSE_PUBLISHER_ID=` and `config:cache`.

## Picture library (live 2026-12-03)

Asked at the 2 Dec newsroom meeting: reuse pictures already on the site instead of uploading them again. Panel:
Newsroom > **Picture library** (grid of thumbnails, search by caption/keyword, upload, edit caption, hide), and
"Choose from the library" beside the hero image's label and as a toolbar button ("Picture from the library") in the story text.
Code: `app/Support/Media/MediaLibrary.php`, `app/Filament/Support/MediaLibraryActions.php`, `app/Filament/Resources/Media/`.

- Full release (PHP, a migration, `lang/`). Migration `2026_12_03_100000_create_media_table` creates `media` (path
  unique, alt_ar/alt_en, keywords, width/height/size, uploaded_by, hidden_at). New permission `media.manage` (edit and
  hide any picture): in the Editor-in-chief bundle, admins have every permission; journalists browse, reuse, upload and
  caption their own uploads.
- After `migrate`, fill the library from the stories and the `articles/` folder. Report first, then write; it only adds
  rows and fills blank captions, never moves, renames or deletes a file, and is safe to run again:
  `php artisan sisi:media-backfill --dry-run`, then
  `php artisan sisi:media-backfill --max-thumbnails=300` (repeat until it reports no thumbnail missing). The thumbnail
  is the 480 px WebP the hero images already have (`articles/variants/thumb/`); only pictures in story texts and stray
  files need one made (~0.3 s each on this host). `--max-thumbnails=0` fills the rows only; a picture without a
  thumbnail still shows, at full size, so the grid is slower until the thumbnails exist.
- From then on every story save adds its pictures (ArticleWriter), so the backfill is a one-off.
- Deleting: "Remove from library" only hides the row (`hidden_at`); the file and every story using it are untouched,
  and `media.manage` can show it again (filter "Hidden pictures"). Nothing in the library deletes a file. A replaced
  hero image that is in the library is no longer deleted (ArticleObserver), so it stays reusable.
- Rollback: re-install the previous tarball; the `media` table can stay (unused), or drop it with
  `php artisan migrate:rollback --step=1` BEFORE re-installing the old code. Thumbnails made by the backfill are
  ordinary variant files, harmless to the old code. A permission override that ticked `media.manage` for someone is
  ignored by the old code.

## Different picture for the English version (branch feat/english-hero, not deployed yet)

Newsroom request: the English edition can show its own main picture. Story form > Hero image > **Different picture for
the English version** (صورة مختلفة للنسخة الإنجليزية): same upload rules and "Choose from the library" as the hero, its own
caption, same lock as the hero. Empty = English shows the shared hero exactly as before; Arabic never uses it.

- Full release (PHP, Blade, `lang/`, a migration). Migration `2026_12_04_100000_add_english_hero_to_articles` adds two
  nullable columns to `articles` (`hero_image_en`, `hero_caption_en`). Additive, no backfill, nothing to run after it.
- Stored on the shell, not on `article_translations`: journalists set it while writing the Arabic, before the
  automatic translation creates the English row, and the translator never writes the shell (re-translation cannot set
  or clear it). Read only through `ArticleTranslation::heroImage()` / `heroCaption()` (story page, all cards, og/twitter
  image, JSON-LD, RSS enclosure). Variants, library registration and file clean-up as for the hero (`ArticleObserver`).
- In the seconds between the code sync and `migrate`, story saves in the panel can fail (unknown column); public pages
  only read a missing attribute as empty, so they keep showing the shared hero.
- Rollback: re-install the previous tarball; the columns can stay (ignored by the old code) or go with
  `php artisan migrate:rollback --step=1` BEFORE re-installing. English pictures uploaded meanwhile stay on disk and in
  the picture library.

## Top info bar and hidden read counts (branch feature/top-bar, not deployed yet)

Newsroom requests (as on masrawy.com / elbalad.news):
- **Read counts are no longer shown to readers** (cards, latest-news timeline, story byline). `view_count` is still
  counted; the panel's story list (views column) is unchanged (Most Read and the dashboard: see "Readership" below).
- **Info items in the existing top bar** above the logo, beside the date: gold 21K first and in gold (24K and 18K beside
  it from `xl` up, all three in its tooltip) with its update time, the dollar in pounds, Cairo weather (temperature +
  icon). On phones: day and month, gold, dollar, weather; what does not fit scrolls sideways inside the bar.
- **Prayer times moved to the home page** (owner, 2026-12-03): a card "مواقيت الصلاة — القاهرة" at the top of the column
  beside the slider, all five times at once, the next one highlighted (after Isha: tomorrow's, Fajr next), the Hijri date
  (Umm al-Qura, from PHP's intl) and the method note. "أهم الأخبار" stays under it with 2 stories instead of 5 so the
  column stays about the slider's height (all 5 when the info items are switched off). Below `lg` the card sits under
  the slider and the top stories are left out, as before. No dropdown, no JavaScript.
- Code: `App\Services\InfoBar` (what is printed; `prayerCard()` for the home page), `App\Support\InfoBar\PrayerTimes`
  (computed here, Egyptian General Authority of Survey: Fajr 19.5, Isha 17.5, Shafi'i Asr, Africa/Cairo incl. summer
  time), `App\Services\InfoBarFeeds` + `php artisan sisi:info-bar [--only=weather|rate|gold]` (the only code that
  calls outside sites).
- Panel: Site > Site settings > **Top info bar** (admins): on/off (default on; off leaves the date and language link as
  before and removes the prayer card), gold 21/24/18 per gram typed by hand (they win over the automatic price while the
  21K one is less than 3 days old; the update time is stamped when a price changes), and a dollar rate typed by hand that
  wins over the automatic one until it is emptied.
- Sources: weather from MET Norway (api.met.no, free also for commercial sites, User-Agent `sisi.news/1.0
  (+https://sisi.news)`); dollar from open.er-api.com (no key; its terms require the "Rates By Exchange Rate API" link,
  printed in the footer and the rate's tooltip while the automatic rate is shown); **gold from masrawy.com/gold** (the
  owner's decision): the page's schema.org JSON-LD (`UnitPriceSpecification` "سعر الذهب عيار 21/24/18", EGP), not its
  HTML layout; a 21K price outside 1,000-50,000 EGP or a missing one counts as a failed fetch. User-Agent
  `Mozilla/5.0 (compatible; sisi.news/1.0; +https://sisi.news)`, 8 s timeout; the tooltip names Masrawy as the source.
  Open-Meteo is deliberately not used (non-commercial free tier). Pages never fetch: values are stored as site settings
  `info_weather` / `info_usd_egp` / `info_gold` (JSON); a failed fetch logs a warning and keeps the last good value;
  weather older than 3 hours, a rate older than 72 hours and automatic gold older than 24 hours are hidden. Nothing
  loads from a third party in the browser; the CSP is unchanged.
- **No migration.** Full release (PHP, Blade, `lang/`, CSS/JS, `routes/console.php`).

**The server does not run the Laravel scheduler today** (its crontab has only the backup and `sisi:translate-english`
lines). Without the line below, weather, the dollar and automatic gold never appear (prayer times, the date and typed
gold still do). With the owner's go-ahead, append (do not replace) this line, the same way as the translation job:

    * * * * * cd /home/wxr46gn9f7ld/sisi.news && /usr/local/bin/php artisan schedule:run >> /dev/null 2>&1

It runs `sisi:info-bar --only=weather` at :07 and :37, `sisi:info-bar --only=gold` at :03 and :33, and
`sisi:info-bar --only=rate` at 13 minutes past every fourth hour (`php artisan schedule:list` shows them). After
installing, fill the values right away: `php artisan sisi:info-bar` (prints "Weather: updated." / "Exchange rate:
updated." / "Gold: updated."; failures go to `storage/logs`). If Masrawy changes or blocks the page, gold disappears
after 24 hours unless the newsroom types it in Site settings.

Rollback: re-install the previous tarball; the stored `info_*`, `gold_*`, `usd_egp_*` settings rows are ignored by the
old code (and the cron line then only runs nothing).

## Readership: rolling 24-hour Most Read, visitors, dashboard (branch feature/analytics, not deployed yet)

Owner's plan of 2026-12-05 (BBC/Guardian rolling Most Read, NYT-style day/week/month lists):
- **Most Read on the site** (home sidebar, story page) now ranks by reads in the **rolling last 24 hours** among stories
  **published in the last 3 days**, per language, visible only, top 5, cached 5 minutes (`site.cache.most_read`). Before
  it summed calendar days for stories published in the last 24 hours. One ranking, `App\Services\ReadRanking`, serves
  the site (`App\Services\MostRead`) and the dashboard, so both always show the same list.
- **Transition:** the 24 hours come from a new hourly table that starts empty at deploy. Until it holds a bucket older
  than the 24-hour window (about one day after the deploy), the ranking uses the daily rows of today and yesterday
  (Cairo days) instead; it switches by itself.
- **Daily read rows are now Cairo days** (`article_daily_views.day`; before: UTC dates). Older rows keep their UTC
  dates; the deploy day may hold up to 2 hours of the next/previous day. `view_count` is unchanged.
- **Visitors** (cookieless): `App\Http\Middleware\CountSiteTraffic` on the public `/{locale}` pages counts a page view per
  HTML page served with status 200 (GET only; no bots, no signed-in staff, no feeds, redirects, 404s, admin or assets)
  and one visitor per person per Cairo day, recognised by `hash_hmac(sha256, IP + user agent, APP_KEY + date)`. The
  salt changes daily and is never stored: no IP, no user agent, no cookie. Two small queries per page; a failure is
  logged, never shown. **Visitor numbers start at the deploy**; multi-day visitor figures are sums of daily visitors.
  Pages are not cached in front of PHP (no-cache, no page cache in `.htaccess`), so every view is seen. If a CDN or
  proxy is ever put in front (docs/ROADMAP.md), `$request->ip()` must be the visitor's (trusted proxies) and cached
  pages would no longer be counted.
- **Dashboard** (every panel user, like the old widget): Readership cards (reads today vs yesterday by the same hour,
  reads over the last 7 and 30 complete days vs the period before, visitors today and over the last 7 days; "—" and
  "Counted from <date>" until visits exist), a 30-day reads chart (Arabic/English), a visitors and page views chart
  (from the deploy day), Most Read with tabs "Last 24 hours" (exactly the site's lists, merged by story, with each
  language's place) / "Last 7 days" / "Last 30 days" (stories published in the period, by reads in the period, Arabic,
  English and total reads), and top sections and writers for 7 or 30 days. Aggregated in SQL, cached 5 minutes
  (`site.cache.analytics`). All dates are Cairo days.
- **Migration** `2026_12_05_100000_create_readership_tables` (additive, no backfill):
  `article_hourly_views` (translation, UTC hour, views), `site_daily_traffic` (Cairo day, locale, page views, visitors;
  kept for good), `site_daily_visitors` (Cairo day, hash). Rollback: `php artisan migrate:rollback --step=1` BEFORE
  re-installing the previous tarball (the old code ignores the tables if they stay).
- **Scheduled** (the `schedule:run` cron line, see "Top info bar" above): `sisi:prune-analytics` daily at 03:17 UTC
  deletes hourly buckets older than 8 days and visitor hashes older than yesterday. `php artisan schedule:list` shows it.
- Full release (PHP, Blade, `lang/`, `routes/`, `bootstrap/app.php`, `config/site.php`), then `php artisan migrate --force`
  and `php artisan config:cache`. Between the code sync and `migrate` the home and story pages answer 500 (Most Read
  reads the new hourly table; the counters only log their failure), so run `migrate` right after the sync.

## Matches card on the home page (live 2026-12-30)

The owner asked for football matches in the place of "أهم الأخبار" beside the slider, with ESPN as the source.
- Code: `App\Services\MatchFeed` (the only code that calls the sources), `App\Services\MatchCard` (what is printed),
  `App\Support\Matches\Teams` (Arabic team names by id), `php artisan sisi:matches [--live]`.
- **Egyptian teams only (owner, 2027-01-01):** the next five matches, each with its date: the Egyptian league, the
  Egyptian clubs in the African cups, and the national team. With none to show, the top stories come back.
- Two sources. ESPN (undocumented endpoint, may change without notice) for the African cups and the national team; it
  has no Egyptian league, and takes `dates=YYYYMM` or `YYYYMMDD`, never a range. TheSportsDB (league 4829, its free
  public key) for the Egyptian league, read by round: its by-day list stops at three matches. Its scores may come late.
  Check its terms for a site with ads; a paid key goes in `MatchFeed::LEAGUE_URL`.
- An Egyptian club new to the African cups must be added to `Teams::EGYPTIAN` (ESPN id) to be shown.
- The Egyptian-only version is live since 2027-01-01, installed as `~/sisi.news-uploads/matches-egypt-20270101/`
  (undo: its `undo.sh`).
- Stored in the cache (`site:matches:v2`), not in site settings, so a new score does not empty the page cache.
  `optimize:clear` in an install empties it: run `php artisan sisi:matches` after installing (else the next live run,
  within ten minutes, does it).
- **Needs the `schedule:run` cron line** (see "Top info bar"). No migration. Installed as a package of changed files
  in `~/sisi.news-uploads/matches-20261230/` (replaced files in its `prev/`; undo with its `undo.sh`).
- On 2026-12-30 the account's crontab held NO sisi.news line at all (only the silkamarket backup): the scheduler, the
  nightly backup and the translation job were gone, which is why gold, the dollar and the weather had disappeared.
  The install put the `schedule:run` line back. The backup and `sisi:translate-english` lines were NOT restored.

## Real readers only, and five more crawlers refused (2027-01-01)

Why: the dashboard showed 5,000-11,000 visitors a day while the access logs of December show 200-400 people. The counter
took every page served to any user agent that did not call itself a crawler; about 95% of those "visitors" were crawlers
with a browser's user agent (one page per address, from data centres, never loading a style sheet or a picture) and
Facebook's link previewer.
- A page view, a visitor and a story read are now counted only when the page's own script reports them:
  `resources/js/reader-count.js` posts to `/{locale}/seen` once the page is visible (`SeenController`, behind the CSRF
  check, 300 a minute per address). `App\Services\SiteTraffic` replaces the `CountSiteTraffic` middleware;
  `ViewCounter` is called from there only. Serving a page no longer writes to the database.
- So Most Read follows people too, from a day after the update on. Old numbers are kept as they were counted.
- The dashboard does not compare across the change: until a comparison no longer reaches back before
  `site.real_readers_since` (2027-01-02), the cards and charts say that earlier numbers included bots.
- Not counted: readers without JavaScript, and a crawler that runs a full browser from a home address still is.
- `public/.htaccess` and `robots.txt` also refuse meta-externalagent, meta-webindexer, HatchFeed, RiverBot and
  SportsAPIResearchBot (owner's decision). `facebookexternalhit` (link previews on Facebook and WhatsApp) is not refused.
- **No migration.** Installed as a package: `deploy/packages/build-reader-count.sh <base> <out>`, upload and unpack the
  `.tgz` in `~/sisi.news-uploads/`, `bash ~/sisi.news-uploads/reader-count-20270101/install.sh` (undo: its `undo.sh`).

## Rollback

- Code: re-run step 3 with the previous tarball from `~/sisi.news-uploads/`.
- Style-only change (step 7): `cd ~/sisi.news/public/build && mv manifest.json.prev manifest.json`.
- Small update (step 8): `cp -a ~/sisi.news-uploads/<name>-prev/. ~/sisi.news/ && cd ~/sisi.news && php artisan view:clear && php artisan view:cache`
  (a file that was new in that update stays behind, unused, unless deleted by hand).
- https: delete `storage/app/force-https`, set `APP_FORCE_HTTPS=false` and `SESSION_SECURE_COOKIE=false` in `.env`, `php artisan config:cache`.
- Data: restore from `~/sisi.news-backups/sisi-db-*.sql.gz` and `sisi-files-*.tgz`.

## Picture backup: hard-linked daily folders (2026-12-03)

The nightly pictures backup was a full `tar` of `storage/app/public` every night (580 MB a night and growing, 14 kept:
~7 GB of the account's 50 GB quota) and failed whenever a picture was uploaded during the run (`tar: file changed as we
read it`, 28 Nov and 2 Dec). `deploy/backup.sh` (installed as `~/sisi.news-backups/backup.sh`; previous version kept as
`backup.sh.before-20261203`) now copies the pictures with `rsync --link-dest` into `pics-<TS>/`: unchanged files are
hard links to the previous night, so a night costs only its new pictures (first run 576 MB, second 0.7 MB) and every
folder is still a complete copy. Restore: `cp -a ~/sisi.news-backups/pics-<TS>/public/. ~/sisi.news/storage/app/public/`.
Retention reads the date in the name. The old `sisi-files-*.tgz` age out by 16 Dec. Removed the same day: the partial
`.sisi-files-20261128-1741.tgz.tmp` (470 MB) and the duplicate 21 Nov 22:32/23:02 backups.

## Videos inside stories (live 2026-12-03)

Journalists put a video anywhere in a story: **Insert video** (film icon, next to the picture button) in the story
editor, paste the link, **Insert**. The editor shows a video card (YouTube picture or the service's name, the link,
a note); the pencil on the card changes the link, the bin removes it, and the card can be dragged. A link the site
cannot show is refused in the dialog, in the panel's language, with what to paste instead.

- Links: YouTube (watch, youtu.be, Shorts, live, m.youtube), Facebook (page videos, watch?v=, reels; fb.watch and
  facebook.com/share/v|r short links are followed once, at insert time, from the server), Instagram (posts, reels),
  TikTok (@account/video/..., m.tiktok, vm./vt.tiktok and tiktok.com/t short links followed the same way), X/Twitter
  status links, Vimeo (incl. unlisted vimeo.com/<id>/<hash>). Code: `App\Enums\VideoProvider` (parsing + fixed
  templates), `App\Support\Video\*`, `App\Filament\Support\VideoBlock`, `App\Support\Html\ReaderVideos`.
- Stored: the editor's own block placeholder (`<div data-type="customBlock" data-id="video" data-config="{url}">`),
  rebuilt by `HtmlSanitizer` from provider + id. Raw iframes in staff HTML are still removed.
- Story page: click-to-play box (16:9; 9:16 for Shorts, reels and TikTok; Instagram's own card), nothing is loaded from
  the service before the reader presses play; YouTube shows its thumbnail as the poster (from i.ytimg.com, already
  allowed by img-src). An X post is a link card: X has no player that works without its script, and no script is added.
  CSP: only the story route, and only when its body has videos, gets `frame-src` with exactly the players it uses
  (youtube-nocookie.com, player.vimeo.com, www.facebook.com, www.instagram.com, www.tiktok.com).
- English edition: videos are sent to Gemini as tokens and put back unchanged (a video the model drops is appended).
- **No migration.** Full release (PHP, Blade, lang and assets change). Then `php artisan cache:clear` is NOT needed
  (config/purify.php is unchanged). Privacy page: like the Live section, the owner may want a line saying that stories
  can contain videos from these services which load only after pressing play (not done here).

## Release of 2026-12-03 (videos, picture library, AdSense)

Full release `sisi-news-20261203-090615.tgz` (commit 5927086; previous `sisi-news-20261203-065958.tgz` kept in
`~/sisi.news-uploads/`). Backup `sisi-db-20261203-0016.sql.gz` (server time) taken just before. Migration
`create_media_table` ran; `sisi:media-backfill` added 1,990 pictures and made 84 of 85 missing thumbnails (one picture
could not be read and shows full size). `deploy/one-off/2026-12-03-adsense-pages.php` ran (dry run first): privacy page
got the "Advertising" section, the About page lost only its "No advertising" bullet (owner's decision: the About page
says nothing about ads); Contact page created by `db:seed`. Checked after install: home, a story, /admin/login, the
contact/privacy/about pages answer 200; `/ads.txt` serves the publisher line; the home CSP carries `'strict-dynamic'`
and the Google hosts, and a browser reports no CSP violation for the AdSense loader. All ad slots are off.

## Page cache for readers (branch perf/page-cache, 2026-12-09)

Why: on 8 Dec 2026, 20:00-21:00 UTC (22:00-23:00 Cairo), one English story shared on Facebook brought ~4,600 reads in an
hour (normal: ~300). Every read rebuilt the page (about 15 queries + Blade), the hosting account hit its CPU/process
limit and the host answered "Resource Limit Is Reached" / 503 to sisi.news AND the other sites on the account.
`laravel.log` shows nothing for that hour: the host refused the requests before PHP.

What: `App\Http\Middleware\CachePublicPages` (alias `page-cache`, on the `{locale}` group inside `traffic`) keeps the
HTML of home, section, tag, story, writer, static and live pages in `storage/framework/page-cache/` (one file per URL,
`App\Support\PageCache`) for anonymous readers. Response header `X-Page-Cache: HIT | MISS | STALE`.
- Fresh for `PAGE_CACHE_TTL` seconds (default 120). Saving/deleting any reader-visible model (story, translation,
  section, tag, page, live stream, setting, picture, user) empties the cache at once (a "generation" file).
- While one request rebuilds a page, other readers get the previous copy (up to 10 min old) instead of piling up.
- Still counted on a cached page: page views, daily visitors, story reads (the middleware records the read).
- Per reader on every hit: the newsletter form's CSRF token and the CSP nonce (stored as placeholders).
- Tracking tags (`?fbclid=` that Facebook adds to every shared link, `utm_*`, `gclid`, ...) are left out of the cache
  key, so readers coming from a share get the cached page.
- Never cached: signed-in staff, a request with flashed data (newsletter message, form errors), other query strings
  than `?page=` / `?g=`, search, feeds, non-200 or `no-store` answers.
- `sisi:prune-page-cache` (hourly at :23 via schedule:run) deletes pages not rebuilt in the last hour (file-count
  limit of the account); `--all` empties it.
- Off switch without a deploy: `PAGE_CACHE=false` in `~/sisi.news/.env`, then `php artisan config:cache`.

## AdSense review settings (TEMPORARY, live 2026-12-15) — revert later

AdSense rejected the site for "low-value content" (2026-12). Two switches in `config/site.php` keep the weakest
content out of Google's review. Their code defaults ARE the temporary state, so the live `.env` needs nothing now:

- `SITE_INDEX_ENGLISH` (default `false`): every English page carries `<meta name="robots" content="noindex, follow">`
  (and therefore no AdSense loader), and English URLs leave `/sitemap.xml` (hreflang included) and `/news-sitemap.xml`.
  Readers can still open the English edition.
- `SITE_NAV_MIN_STORIES` (default `10`): a section with fewer visible stories in that language stays out of the
  header/footer navigation (`App\Services\SiteNavigation`). Its page still works; it reappears by itself once it has enough.

**To revert** (owner's decision, after the AdSense approval): add to `~/sisi.news/.env`
`SITE_INDEX_ENGLISH=true` and `SITE_NAV_MIN_STORIES=0`, then `php artisan config:cache` and
`php artisan sisi:prune-page-cache --all`. Later, a code change can make those values the defaults again.
The test suite runs with the reverted values (`phpunit.xml`); `AdsenseReviewSettingsTest` covers both switches.
