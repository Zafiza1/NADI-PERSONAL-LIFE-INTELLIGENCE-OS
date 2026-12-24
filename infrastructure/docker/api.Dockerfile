FROM composer:2 AS vendor
WORKDIR /app
COPY apps/api/composer.json apps/api/composer.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --ignore-platform-reqs
COPY apps/api .
RUN composer dump-autoload --optimize --no-dev --no-scripts

FROM php:8.3-fpm-alpine
RUN apk add --no-cache libpq \
    && apk add --no-cache --virtual .build postgresql-dev \
    && docker-php-ext-install pdo_pgsql opcache bcmath \
    && apk del .build
WORKDIR /app
COPY --from=vendor /app .
COPY infrastructure/docker/php.ini /usr/local/etc/php/conf.d/nadi.ini
COPY infrastructure/docker/fpm.conf /usr/local/etc/php-fpm.d/zz-nadi.conf
COPY infrastructure/docker/entrypoint.sh /usr/local/bin/nadi-entrypoint
# A Windows checkout may carry CRLF, which breaks the script's first line.
RUN sed -i 's/\r$//' /usr/local/bin/nadi-entrypoint && chmod +x /usr/local/bin/nadi-entrypoint && chown -R www-data:www-data storage bootstrap/cache
USER www-data
ENTRYPOINT ["nadi-entrypoint"]
CMD ["php-fpm"]
