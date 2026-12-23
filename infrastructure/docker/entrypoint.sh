#!/bin/sh
set -e
: "${APP_KEY:?APP_KEY is required. See README.md, step 2.}"
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
php artisan migrate --force
exec "$@"
