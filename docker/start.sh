#!/bin/sh
# Container start-up for the Render web service.
set -eu

# Check the secret first, so a missing password never leaves a half-prepared database
test -n "${ADMIN_PASSWORD:-}" || { echo 'ADMIN_PASSWORD must be set in the Render environment.' >&2; exit 1; }

# Everything below runs as www-data, so files Laravel creates (logs, caches) stay writable for Apache
as_app() { runuser -u www-data -- "$@"; }

as_app php artisan migrate --force
as_app php artisan db:seed --force
as_app php artisan optimize

# The scheduler: auto clock-out at closing time, booking reminders, no-show detection,
# ban release. It must run next to the web server or those jobs never happen.
as_app php artisan schedule:work &

exec apache2-foreground
