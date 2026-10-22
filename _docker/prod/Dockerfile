# Production image: code and prod-only dependencies baked in, PHP-FPM on 9000.
# The same image runs core's Messenger worker and outbox relay — the deploy
# compose file overrides the command. The dev image (_docker/Dockerfile) stays
# as it is: there the code is a bind mount.
#
# Patch version pinned: 8.5.12 fixes CVE-2026-109618/109619 (unauthenticated
# RCE in PHP request handling). Raise it on every PHP security release.
FROM php:8.5.12-fpm

RUN apt-get update && apt-get install -y --no-install-recommends \
        libpq-dev \
        libicu-dev \
        libzip-dev \
        librabbitmq-dev \
        unzip \
    # pcntl lets `messenger:consume` stop on SIGTERM between messages instead
    # of being killed in the middle of one when the container is replaced.
    # OPcache is built into PHP 8.5 and only needs the settings in php.ini.
    && docker-php-ext-install pdo_pgsql intl zip pcntl \
    && pecl install amqp \
    && docker-php-ext-enable amqp \
    && rm -rf /var/lib/apt/lists/* /tmp/pear \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
COPY _docker/prod/php.ini /usr/local/etc/php/conf.d/zz-prod.ini
COPY _docker/prod/php-fpm.conf /usr/local/etc/php-fpm.d/zz-prod.conf

ENV APP_ENV=prod \
    APP_DEBUG=0

WORKDIR /var/www

COPY composer.json composer.lock symfony.lock ./
RUN composer install --no-dev --no-scripts --no-autoloader --prefer-dist --no-interaction --no-progress

COPY . .

# JWT keys and uploaded audio live in volumes; the directories are created here
# so the volumes start out owned by www-data.
RUN composer dump-autoload --no-dev --classmap-authoritative \
    && php bin/console cache:warmup \
    && mkdir -p config/jwt var/audio-assets \
    && chown -R www-data:www-data var config/jwt
