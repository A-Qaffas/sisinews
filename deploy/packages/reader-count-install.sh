#!/usr/bin/env bash
# Runs ON THE SERVER: bash ~/sisi.news-uploads/reader-count-20270101/install.sh
# Counts readers by the page's own script and refuses five more crawlers. Built by deploy/packages/build-reader-count.sh.
# Touches only ~/sisi.news and this folder. No migration, no .env, crontab or storage change (the page cache is emptied).
set -euo pipefail

APP="$HOME/sisi.news"
PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PREV="$PKG/prev"
PHP="${PHP:-/usr/local/bin/php}"
OLD=app/Http/Middleware/CountSiteTraffic.php

cd "$PKG"
echo "==> checking the package"
sha256sum -c --quiet NEW.sha256 || { echo "ABORT: the upload is incomplete, nothing was changed"; exit 1; }
[ ! -e "$PREV" ] || { echo "ABORT: already installed once (backup in $PREV), nothing was changed"; exit 1; }

echo "==> checking that the live files are the ones this change was made from"
bad=0
while read -r sum file; do
  live="$(tr -d '\r' < "$APP/$file" 2>/dev/null | sha256sum | cut -d' ' -f1)"
  [ "$live" = "$sum" ] || { echo "    differs from GitHub main: $file"; bad=1; }
done < ORIGINAL.sha256
[ "$bad" -eq 0 ] || { echo "ABORT: the server has other changes, nothing was changed"; exit 1; }

echo "==> backup to $PREV"
while read -r sum file; do mkdir -p "$PREV/$(dirname "$file")"; cp -p "$APP/$file" "$PREV/$file"; done < ORIGINAL.sha256
mkdir -p "$PREV/public/build"; cp -p "$APP/public/build/manifest.json" "$PREV/public/build/manifest.json"

put() {
  for f in "$@"; do
    mkdir -p "$APP/$(dirname "$f")"
    cp "$PKG/files/$f" "$APP/$f.new"; chmod 644 "$APP/$f.new"; mv "$APP/$f.new" "$APP/$f"
  done
}

# The order keeps every request in between working: a file goes in only after everything it uses is there, and an old
# file goes away only after nothing uses it. The pauses let PHP's opcode cache notice the replaced files.
echo "==> new code"
put app/Services/SiteTraffic.php app/Http/Controllers/Site/SeenController.php config/site.php lang/ar.json app/Providers/AppServiceProvider.php
put app/Http/Controllers/Site/ArticleController.php app/Http/Middleware/CachePublicPages.php
sleep 5
put app/Services/ViewCounter.php app/Services/SiteAnalytics.php app/Filament/Widgets/DailyReadsChart.php
put app/Filament/Widgets/DailyVisitorsChart.php app/Filament/Widgets/ReadershipStats.php
cd "$APP"
"$PHP" artisan config:cache
echo "==> routes, then the middleware they no longer use"
put routes/web.php
"$PHP" artisan route:cache
sleep 5
put bootstrap/app.php
sleep 5
rm -f "$APP/$OLD"
echo "==> script and templates"
for f in "$PKG"/files/public/build/assets/*; do cp "$f" "$APP/public/build/assets/"; chmod 644 "$APP/public/build/assets/$(basename "$f")"; done
put public/build/manifest.json
put resources/views/site/article.blade.php resources/views/layouts/site.blade.php
"$PHP" artisan view:clear
"$PHP" artisan view:cache
"$PHP" artisan sisi:prune-page-cache --all
echo "==> crawlers"
put public/robots.txt public/.htaccess
echo "DONE. To undo: bash $PKG/undo.sh"
