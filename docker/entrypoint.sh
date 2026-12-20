#!/bin/sh
set -eu

if [ -z "${APP_KEY:-}" ]; then
    echo "ERROR: APP_KEY environment variable is not set. Generate one with: php artisan key:generate --show" >&2
    exit 1
fi

mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache

attempt=1
until php artisan migrate --force --no-interaction; do
    if [ "$attempt" -ge 10 ]; then
        echo "ERROR: Database migrations failed after ${attempt} attempts." >&2
        exit 1
    fi
    echo "Migration attempt ${attempt} failed, retrying in 3 seconds..."
    attempt=$((attempt + 1))
    sleep 3
done

if [ "${SEED_DATABASE:-true}" = "false" ]; then
    echo "Skipping database seeding (SEED_DATABASE=false)."
else
    echo "Seeding database..."
    php artisan db:seed --force --no-interaction
fi

php artisan package:discover --no-interaction
php artisan optimize

php artisan schedule:work --no-interaction &

exec php artisan serve --host=0.0.0.0 --port="${PORT:-8000}"
