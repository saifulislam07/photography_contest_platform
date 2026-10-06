#!/usr/bin/env bash
#
# Zero-downtime deploy (Phase 20). Each deploy is built in its own releases/<time> folder;
# traffic switches with one atomic symlink swap, so a failed build never reaches users.
#
#   /var/www/photo-contest/
#     releases/20271104-213000/   ← built here
#     shared/.env  shared/storage ← kept across releases
#     current -> releases/…       ← Nginx root is current/public
#
# Usage (as the deploy user, from anywhere):  deploy/deploy.sh [git-ref]
# Forge / Ploi: paste the body of main() into the site's deploy script.
#
set -euo pipefail

APP_DIR="${APP_DIR:-/var/www/photo-contest}"
REPO="${REPO:-git@github.com:saifulislam07/photography_contest_platform.git}"
REF="${1:-master}"
KEEP_RELEASES="${KEEP_RELEASES:-5}"
PHP="${PHP:-php8.4}"
PHP_FPM_SERVICE="${PHP_FPM_SERVICE:-php8.4-fpm}"

RELEASE="$(date -u +%Y%m%d-%H%M%S)"
RELEASE_DIR="$APP_DIR/releases/$RELEASE"
SHARED="$APP_DIR/shared"

log() { printf '\n\033[1;34m▶ %s\033[0m\n' "$*"; }

main() {
    log "Release $RELEASE ($REF)"
    mkdir -p "$APP_DIR/releases" "$SHARED/storage"
    git clone --quiet --depth 1 --branch "$REF" "$REPO" "$RELEASE_DIR"
    cd "$RELEASE_DIR"
    git rev-parse --short HEAD > RELEASE    # Sentry release (config/sentry.php) + browser SDK

    log "Shared .env and storage"
    ln -sfn "$SHARED/.env" .env
    rm -rf storage && ln -sfn "$SHARED/storage" storage
    mkdir -p "$SHARED/storage/framework/"{cache/data,sessions,views} "$SHARED/storage/logs" "$SHARED/storage/app/public"

    log "Composer"
    composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader --classmap-authoritative

    log "Frontend build"
    npm ci --no-audit --no-fund
    VITE_SENTRY_RELEASE="$(cat RELEASE)" VITE_SENTRY_ENVIRONMENT="$(grep -E '^APP_ENV=' .env | cut -d= -f2)" npm run build
    npm run check:bundle
    rm -rf node_modules

    log "Database"
    # Migrations must work with the release still serving traffic (add columns first,
    # remove them in a later deploy). See docs/runbook.md → "Deploy".
    $PHP artisan migrate --force
    $PHP artisan db:seed --class=RolesAndPermissionsSeeder --force

    log "Caches"
    $PHP artisan optimize          # config, events, routes, views
    $PHP artisan settings:discover # spatie/laravel-settings class map
    $PHP artisan settings:clear-cache
    $PHP artisan storage:link --force

    log "Switch"
    ln -sfn "$RELEASE_DIR" "$APP_DIR/current.tmp"
    mv -Tf "$APP_DIR/current.tmp" "$APP_DIR/current"

    # OPcache keeps compiled files (validate_timestamps=0): reload FPM gracefully to see the new release.
    sudo systemctl reload "$PHP_FPM_SERVICE"
    # Workers finish their current job and restart on the new code (Supervisor brings Horizon back).
    $PHP "$APP_DIR/current/artisan" horizon:terminate
    $PHP "$APP_DIR/current/artisan" queue:restart

    log "Clean up old releases"
    ls -1dt "$APP_DIR"/releases/*/ | tail -n +$((KEEP_RELEASES + 1)) | xargs -r rm -rf

    log "Smoke check"
    curl -fsS "${HEALTH_URL:-http://127.0.0.1/health}" -H "Host: ${APP_HOST:-localhost}" || {
        echo "Health check failed — consider deploy/rollback.sh" >&2
        exit 1
    }

    log "Deployed $RELEASE ($(cat "$RELEASE_DIR/RELEASE"))"
}

main "$@"
