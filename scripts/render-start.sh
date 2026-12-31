#!/bin/bash
set -euo pipefail
[[ "$APP_ENV" == production && "$APP_DEBUG" == false && "$SESSION_SECURE_COOKIE" == true ]]
sed -i "s/^Listen 80$/Listen ${PORT:-10000}/" /etc/apache2/ports.conf
sed -i "s/:80>/:${PORT:-10000}>/" /etc/apache2/sites-available/000-default.conf
if [[ "${LEDGER_MAINTENANCE:-false}" == true ]]; then
    exec apache2-foreground
fi
: "${APP_KEY:?}" "${DB_HOST:?}" "${DB_PASSWORD:?}" "${DB_DATABASE:?}" "${DB_USERNAME:?}"
test -r "$MYSQL_ATTR_SSL_CA"
export APP_KEY="base64:$(php -r 'echo base64_encode(hash("sha256", getenv("APP_KEY"), true));')"
php artisan migrate --force
php artisan route:cache
php artisan queue:work --sleep=5 --tries=3 --timeout=75 &
worker=$!
php artisan schedule:work &
scheduler=$!
apache2-foreground &
web=$!
trap 'kill "$web" "$worker" "$scheduler" 2>/dev/null || true' EXIT
trap 'exit 0' TERM INT
wait -n
exit 1
