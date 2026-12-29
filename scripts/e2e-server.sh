#!/usr/bin/env bash
# Starts a throwaway copy of the site for the browser tests (npm run test:browser).
# Its own SQLite file with fresh sample data; never the real database. Mail is kept in memory, SMS is logged.
set -euo pipefail
cd "$(dirname "$0")/.."
PORT="${E2E_PORT:-8123}"
# 127.0.0.1 unless asked: E2E_HOST=192.168.1.20 lets phones on the same Wi-Fi open it (sample data only), for
# the usability checks in docs/MENTOR-CHECK-A7.md.
HOST="${E2E_HOST:-127.0.0.1}"

export APP_ENV=local APP_DEBUG=false APP_URL="http://$HOST:$PORT"
export DB_CONNECTION=sqlite DB_DATABASE="$PWD/database/e2e.sqlite"
# Many screens poll and save at once (the whole-day rehearsal): wait for a lock instead of failing.
export DB_BUSY_TIMEOUT=5000 DB_JOURNAL_MODE=wal
# The cache is files, not the database: counting requests there reads then writes, and SQLite refuses the second of two
# screens at once ("database is locked", a Server Error) however long it may wait. MariaDB, as on the server, does not.
export SESSION_DRIVER=database CACHE_STORE=file QUEUE_CONNECTION=sync
# Stop what the content policy does not allow, so a test fails where the live site would only report it.
export CSP_MODE=enforce
export MAIL_MAILER=array MESSAGE_CHANNEL=email SMS_DRIVER=log
export REQUIRE_TWO_FACTOR="${E2E_REQUIRE_TWO_FACTOR:-false}" REQUIRE_EMAIL_VERIFICATION=true
export SHOW_CONSENT_LINK_ON_SCREEN=true SEED_DEMO_DATA=true WALL_TOKEN=e2e-wall-token PUBLIC_SIGNUP=true HATUA_SIGNUP=true
export DEMO_ORGANISER_PASSWORD=password DEMO_SAFEGUARDING_PASSWORD=password DEMO_JUDGE_PASSWORD=password DEMO_MENTOR_PASSWORD=password
# The sample event's day is past, and its sign-up forms with it: the tests need them open.
export REGISTRATION_CLOSES=2099-12-31
# Browsers make no passkeys for a bare IP address: passkeys.spec.js opens the site as localhost.
export WEBAUTHN_ID=localhost WEBAUTHN_ORIGINS="http://localhost:$PORT"
export GOOGLE_CLIENT_ID= GOOGLE_CLIENT_SECRET=

[ -f .env ] || { cp .env.example .env; php artisan key:generate --force >/dev/null; }
[ -f public/build/manifest.json ] || npm run build >/dev/null
php artisan config:clear >/dev/null
php artisan cache:clear >/dev/null
rm -f database/e2e.sqlite database/e2e.sqlite-wal database/e2e.sqlite-shm && touch database/e2e.sqlite
php artisan migrate --force --seed >/dev/null
php artisan genalpha:sync-content >/dev/null

# PHP's own server, so the variables above reach the app (artisan serve drops most of them).
cd public && exec php -S "$HOST:$PORT" ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php 2>/dev/null
