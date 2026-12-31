#!/usr/bin/env bash
# Runs ON THE SERVER. Puts back what install.sh replaced, in the opposite order.
set -euo pipefail
APP="$HOME/sisi.news"
PKG="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PREV="$PKG/prev"
PHP="${PHP:-/usr/local/bin/php}"
[ -f "$PREV/public/build/manifest.json" ] || { echo "ABORT: no backup in $PREV"; exit 1; }
back() { for f in "$@"; do cp -p "$PREV/$f" "$APP/$f.new"; mv "$APP/$f.new" "$APP/$f"; done; }
cd "$APP"
back public/.htaccess public/robots.txt resources/views/layouts/site.blade.php resources/views/site/article.blade.php public/build/manifest.json
"$PHP" artisan view:clear
"$PHP" artisan view:cache
back app/Http/Middleware/CountSiteTraffic.php bootstrap/app.php app/Services/ViewCounter.php
sleep 5
back app/Http/Controllers/Site/ArticleController.php app/Http/Middleware/CachePublicPages.php routes/web.php
"$PHP" artisan route:cache
while read -r sum file; do back "$file"; done < "$PKG/ORIGINAL.sha256"
"$PHP" artisan config:cache
"$PHP" artisan sisi:prune-page-cache --all
rm -f app/Services/SiteTraffic.php app/Http/Controllers/Site/SeenController.php
mv "$PREV" "$PREV-undone-$(date +%Y%m%d-%H%M%S)"
echo "UNDONE"
