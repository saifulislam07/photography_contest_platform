#!/usr/bin/env bash
#
# Points `current` back at the previous release (or the one given) and restarts workers.
# Database migrations are NOT rolled back: deploys only add backward-compatible changes,
# so the previous code runs on the newer schema. See docs/runbook.md → "Roll back".
#
# Usage: deploy/rollback.sh [release-folder-name]
#
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/photo-contest}"
PHP="${PHP:-php8.4}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"

current="$(basename "$(readlink -f "$APP_DIR/current")")"

if [[ $# -ge 1 ]]; then
    target="$1"
else
    target="$(ls -1t "$APP_DIR/releases" | grep -vx "$current" | head -n 1)"
fi

if [[ -z "$target" || ! -d "$APP_DIR/releases/$target" ]]; then
    echo "No release to roll back to (current: $current)." >&2
    ls -1t "$APP_DIR/releases" >&2
    exit 1
fi

echo "Rolling back: $current → $target"
ln -sfn "$APP_DIR/releases/$target" "$APP_DIR/current.tmp"
mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"

cd "$APP_DIR/current"
$PHP artisan optimize
$PHP artisan settings:clear-cache
sudo systemctl reload "$PHP_FPM_SERVICE"
$PHP artisan horizon:terminate
$PHP artisan queue:restart

echo "Now serving $target ($(cat RELEASE 2>/dev/null || echo 'unknown commit'))."
