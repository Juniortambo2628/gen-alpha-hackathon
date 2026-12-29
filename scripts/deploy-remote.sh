#!/usr/bin/env bash
# Runs on the VPS as `dev` after GitHub Actions has rsynced a release.
# Usage: bash deploy-remote.sh <release-name>
# The site is the one this release was uploaded to (<base>/releases/<release>/scripts/), so the same script deploys
# genalpha.okjtech.co.ke and hatua.okjtech.co.ke (DECISIONS 123). Each site's own .env says which it is.
set -euo pipefail

RELEASE="$1"
BASE="$(cd "$(dirname "${BASH_SOURCE[0]}")/../../.." && pwd)"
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

# Earlier releases' page files stay reachable (DECISIONS 145): a tab opened before the switch, or PHP still holding
# the last release, asks for them, and without them the page is blank. Their names carry a hash, so none clash.
for OLD in "$BASE"/releases/*/public/build/assets; do
  [ "$OLD" = "$REL/public/build/assets" ] || cp -n "$OLD"/* "$REL/public/build/assets/" 2>/dev/null || true
done

# Atomic switch.
ln -sfn "$REL" "$BASE/current.tmp"
mv -Tf "$BASE/current.tmp" "$BASE/current"

# PHP keeps the release it compiled, by the link's own path, until that release's index.php changes. Touching it makes
# PHP look again, and find this one, within seconds. The server does not allow the reset below (opcache.restrict_api).
for OLD in "$BASE"/releases/*/public/index.php; do
  [ "$OLD" = "$REL/public/index.php" ] || touch "$OLD" || true
done

# Restart queue workers on next cycle, and reset OPcache in PHP-FPM via a token-protected URL.
"$PHP" artisan queue:restart || true
TOKEN="$(grep -E '^DEPLOY_HOOK_TOKEN=' "$SHARED/.env" | cut -d= -f2- || true)"
# The site's own address from .env, so a domain change (tototechfest.okjtech.co.ke) needs no edit here.
URL="$(grep -E '^APP_URL=' "$SHARED/.env" | cut -d= -f2- | tr -d '"' || true)"
URL="${URL:-https://$(basename "$(dirname "$BASE")")}"
if [ -n "$TOKEN" ]; then
  sleep 3
  curl -fsS -m 10 -X POST -H "X-Deploy-Token: $TOKEN" "$URL/_deploy/opcache-reset" || echo "opcache reset skipped"
  echo
fi

# Is the new code what visitors get? Its pages name this build's own script, and PHP itself says which release it runs:
# a release that only changes server code keeps the last one's script name.
APP_JS="$(grep -oE 'assets/app-[A-Za-z0-9_-]+\.js' "$REL/public/build/manifest.json" | head -n 1 || true)"
LIVE=no
for _ in 1 2 3 4 5 6; do
  PAGE="$(curl -fsS -m 10 "$URL/login" 2>/dev/null || true)"
  RUNNING="\"release\":\"$RELEASE\""
  [ -z "$TOKEN" ] || RUNNING="$(curl -fsS -m 10 -X POST -H "X-Deploy-Token: $TOKEN" "$URL/_deploy/opcache-reset" 2>/dev/null || true)"
  if [ -n "$APP_JS" ] && [[ "$PAGE" == *"$APP_JS"* ]] && [[ "$RUNNING" == *"\"release\":\"$RELEASE\""* ]]; then LIVE=yes; break; fi
  sleep "${CHECK_WAIT:-5}"
done

# Keep the five newest releases.
cd "$BASE/releases"
ls -1t | grep -v '^initial$' | tail -n +6 | xargs -r rm -rf

if [ "$LIVE" = no ]; then
  echo "::error::$RELEASE is in place on $URL, but PHP still serves the release before it. On the server, as root: systemctl reload php8.3-fpm"
  exit 1
fi
echo "Deployed $RELEASE to $BASE"
