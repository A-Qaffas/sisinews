#!/usr/bin/env bash
# Packs the reader-count update (run in Git Bash, after npm run build and with everything committed):
#   deploy/packages/build-reader-count.sh <base-commit> <output-dir>     base-commit = what the server runs now
set -euo pipefail
BASE="${1:?base commit}"; OUT="${2:?output dir}"; NAME=reader-count-20270101
cd "$(dirname "${BASH_SOURCE[0]}")/../.."
[ -z "$(git status --porcelain)" ] || { echo "ABORT: commit first"; exit 1; }
rm -rf "${OUT:?}/$NAME"; mkdir -p "$OUT/$NAME/files"
CHANGED=$(git diff --name-only "$BASE" HEAD -- app bootstrap config lang public resources/views routes)
for f in $CHANGED; do
  if git cat-file -e "$BASE:$f" 2>/dev/null; then echo "$(git show "$BASE:$f" | tr -d '\r' | sha256sum | cut -d' ' -f1) $f"; fi
done > "$OUT/$NAME/ORIGINAL.sha256"
for f in $CHANGED; do
  if git cat-file -e "HEAD:$f" 2>/dev/null; then mkdir -p "$OUT/$NAME/files/$(dirname "$f")"; git show "HEAD:$f" | tr -d '\r' > "$OUT/$NAME/files/$f"; fi
done
mkdir -p "$OUT/$NAME/files/public/build/assets"
cp public/build/manifest.json "$OUT/$NAME/files/public/build/"
cp public/build/assets/*.js public/build/assets/*.css "$OUT/$NAME/files/public/build/assets/"
tr -d '\r' < deploy/packages/reader-count-install.sh > "$OUT/$NAME/install.sh"
tr -d '\r' < deploy/packages/reader-count-undo.sh > "$OUT/$NAME/undo.sh"
(cd "$OUT/$NAME" && find files -type f -print0 | sort -z | xargs -0 sha256sum > NEW.sha256 && tar --force-local -czf "../$NAME.tgz" -C .. "$NAME")
echo "$OUT/$NAME.tgz"; find "$OUT/$NAME/files" -type f | sed "s#$OUT/$NAME/files/##"
