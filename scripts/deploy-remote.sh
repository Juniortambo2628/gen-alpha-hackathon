#!/usr/bin/env bash
# Runs on the VPS as `dev` after GitHub Actions has rsynced a release.
# Usage: bash deploy-remote.sh <release-name>
set -euo pipefail

RELEASE="$1"
BASE="/home/dev/web/genalpha.okjtech.co.ke/app"
REL="$BASE/releases/$RELEASE"
SHARED="$BASE/shared"
PHP="${PHP_BIN:-/usr/bin/php8.3}"
[ -x "$PHP" ] || PHP="$(command -v php)"

cd "$REL"

# Shared state: .env and storage live outside releases.
ln -sfn "$SHARED/.env" "$REL/.env"
rm -rf "$REL/storage"
ln -sfn "$SHARED/storage" "$REL/storage"
mkdir -p "$SHARED/storage/framework/"{cache/data,sessions,views} "$SHARED/storage/logs" "$SHARED/storage/app/public"
mkdir -p "$REL/bootstrap/cache"

"$PHP" artisan migrate --force
"$PHP" artisan genalpha:sync-content
"$PHP" artisan db:seed --class='Database\Seeders\DemoSeeder' --force
"$PHP" artisan storage:link --force || true   # absolute link: --relative needs symfony/filesystem
"$PHP" artisan optimize   # config, routes, views, events

# Atomic switch.
ln -sfn "$REL" "$BASE/current.tmp"
mv -Tf "$BASE/current.tmp" "$BASE/current"

# Restart queue workers on next cycle, and reset OPcache in PHP-FPM via a token-protected URL.
"$PHP" artisan queue:restart || true
TOKEN="$(grep -E '^DEPLOY_HOOK_TOKEN=' "$SHARED/.env" | cut -d= -f2- || true)"
if [ -n "$TOKEN" ]; then
  sleep 3
  # The site's own address from .env, so a domain change (tototechfest.okjtech.co.ke) needs no edit here.
  URL="$(grep -E '^APP_URL=' "$SHARED/.env" | cut -d= -f2- | tr -d '"' || true)"
  curl -fsS -m 10 -X POST -H "X-Deploy-Token: $TOKEN" "${URL:-https://genalpha.okjtech.co.ke}/_deploy/opcache-reset" || echo "opcache reset skipped"
fi

# Keep the five newest releases.
cd "$BASE/releases"
ls -1t | grep -v '^initial$' | tail -n +6 | xargs -r rm -rf

echo "Deployed $RELEASE"
