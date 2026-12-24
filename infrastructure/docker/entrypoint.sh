#!/bin/sh
set -e
: "${APP_KEY:?APP_KEY is required. See README.md, step 2.}"
php artisan package:discover --ansi
php artisan config:cache
php artisan route:cache
# The scheduler shares this image and waits for the api container to migrate.
if [ "$1" = php-fpm ]; then php artisan migrate --force; fi
exec "$@"
