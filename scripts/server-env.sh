#!/usr/bin/env bash
# Sets values in the server's shared .env and reloads the app's config. Run as root on the VPS:
#   bash /home/dev/web/genalpha.okjtech.co.ke/app/current/scripts/server-env.sh KEY value [KEY value ...]
# Values are not printed. Nothing is committed: the .env lives only on the server.
set -euo pipefail
APP=/home/dev/web/genalpha.okjtech.co.ke/app
ENV_FILE="$APP/shared/.env"
[ "$(id -u)" -eq 0 ] || { echo "Run this as root."; exit 1; }
[ $(( $# % 2 )) -eq 0 ] && [ $# -gt 0 ] || { echo "Usage: $0 KEY value [KEY value ...]"; exit 1; }

while [ $# -gt 0 ]; do
  key="$1"; value="$2"; shift 2
  [[ "$key" =~ ^[A-Z][A-Z0-9_]*$ ]] || { echo "Bad key: $key"; exit 1; }
  # Quote the value and escape what .env quoting needs.
  esc=$(printf '%s' "$value" | sed -e 's/\\/\\\\/g' -e 's/"/\\"/g')
  line="$key=\"$esc\""
  if grep -q "^$key=" "$ENV_FILE"; then
    tmp=$(mktemp); awk -v k="$key" -v l="$line" 'BEGIN{FS="="} $1==k{print l; next} {print}' "$ENV_FILE" > "$tmp"
    cat "$tmp" > "$ENV_FILE"; rm -f "$tmp"
  else
    printf '%s\n' "$line" >> "$ENV_FILE"
  fi
  echo "Set $key"
done

chown dev:dev "$ENV_FILE"; chmod 640 "$ENV_FILE"
cd "$APP/current" && sudo -u dev /usr/bin/php8.3 artisan config:cache >/dev/null && echo "Config reloaded."
