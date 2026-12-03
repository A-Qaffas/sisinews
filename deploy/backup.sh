#!/bin/bash
# Runs ON THE SERVER as ~/sisi.news-backups/backup.sh (cron 17:41 server time = 03:41 Cairo). Logs to backup.log.
# Nightly backup for sisi.news, 14-day retention:
#   sisi-db-<TS>.sql.gz  database dump
#   pics-<TS>/public/    the uploaded pictures (storage/app/public) as a plain folder. Each night's folder hard-links
#                        the files that did not change since the previous night, so a night costs only its new pictures
#                        while every folder is still a complete copy. Restore: cp -a pics-<TS>/public/. ~/sisi.news/storage/app/public/
# Until 2026-12-03 the pictures were a full sisi-files-<TS>.tgz every night (580 MB each and growing); those age out below.
# rsync, not tar: a picture uploaded during the run made tar fail the whole backup (28 Nov, 2 Dec).
set -euo pipefail
BK=/home/wxr46gn9f7ld/sisi.news-backups
SRC=/home/wxr46gn9f7ld/sisi.news/storage/app/public
KEEP_DAYS=14
exec 9>"$BK/.lock"
flock -n 9 || exit 0
trap 'echo "$(date -Is) FAILED at line $LINENO" >> "$BK/backup.log"' ERR
umask 077
TS=$(date +%Y%m%d-%H%M)

tmp="$BK/.sisi-db-$TS.sql.gz.tmp"
mysqldump --defaults-extra-file="$BK/.my.cnf" --single-transaction --no-tablespaces --default-character-set=utf8mb4 sisinews_prod | gzip -9 > "$tmp"
mv "$tmp" "$BK/sisi-db-$TS.sql.gz"

prev=$(ls -1d "$BK"/pics-* 2>/dev/null | sort | tail -n 1 || true)
tmpd="$BK/.pics-$TS.tmp"
rm -rf "$BK"/.pics-*.tmp
mkdir "$tmpd"
rc=0
rsync -a ${prev:+--link-dest="$prev/"} "$SRC" "$tmpd/" || rc=$?
[ "$rc" -eq 0 ] || [ "$rc" -eq 24 ] || { echo "$(date -Is) FAILED rsync exit $rc" >> "$BK/backup.log"; rm -rf "$tmpd"; exit 1; } # 24 = a file vanished while copying: fine
mv "$tmpd" "$BK/pics-$TS"
touch "$BK/pics-$TS"

# Retention by the date in the name (a folder's mtime can be older than the run).
cutoff=$(date -d "$KEEP_DAYS days ago" +%Y%m%d)
for f in "$BK"/sisi-db-*.sql.gz "$BK"/sisi-files-*.tgz "$BK"/pics-*; do
  [ -e "$f" ] || continue
  d=$(basename "$f" | grep -oE '[0-9]{8}-[0-9]{4}' | head -n 1 | cut -c1-8 || true)
  if [ -n "$d" ] && [ "$d" -lt "$cutoff" ]; then rm -rf -- "$f"; fi
done

new=$(find "$BK/pics-$TS" -type f -links 1 | wc -l)
echo "$(date -Is) ok db=$(stat -c%s "$BK/sisi-db-$TS.sql.gz") pics=$(find "$BK/pics-$TS" -type f | wc -l) new_pics=$new" >> "$BK/backup.log"
