#!/usr/bin/env bash
# Builds release/shebafile.zip for upload to Hostinger shared hosting
# (vendor included, so the server needs neither SSH nor Composer).
# Run from the project root on your computer or in CI: bash scripts/build-release.sh
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
OUT="$ROOT/release"
rm -rf "$OUT" && mkdir -p "$OUT/shebafile"

git -C "$ROOT" archive HEAD | tar -x -C "$OUT/shebafile"
cd "$OUT/shebafile"
composer install --prefer-dist --no-dev --optimize-autoloader --no-interaction --no-progress
rm -rf tests scripts .github node_modules
find vendor -type d -name .git -prune -exec rm -rf {} +
cd "$OUT" && zip -qr shebafile.zip shebafile
echo "Created $OUT/shebafile.zip"
