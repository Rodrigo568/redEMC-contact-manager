FROM composer:2 AS composer-bin
FROM php:8.4-apache-trixie AS php-runtime
RUN apt-get update \
    && apt-get install -y --no-install-recommends --only-upgrade libzstd1 \
    && dpkg --compare-versions "$(dpkg-query -W -f='${Version}' libzstd1)" ge 1.5.7+dfsg-1+deb13u1 \
    && apt-get install -y --no-install-recommends libicu-dev libicu76 \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql opcache \
    && apt-get purge -y --auto-remove libicu-dev icu-devtools \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers reqtimeout \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
WORKDIR /app

FROM php-runtime AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/*
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer

FROM base AS testing
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts \
    && composer check-platform-reqs
COPY src/ src/
COPY docs/openapi.yaml docs/openapi.yaml

FROM base AS production-dependencies
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY src/ src/
RUN composer dump-autoload --no-dev --optimize

FROM php-runtime AS production
RUN apt-get purge -y --auto-remove $PHPIZE_DEPS curl xz-utils \
    && a2dismod status \
    && rm -rf /usr/local/include/php /usr/local/lib/php/build \
    && rm -f /usr/local/bin/docker-php-ext-* /usr/local/bin/docker-php-source \
        /usr/local/bin/phpize /usr/local/bin/php-config /usr/local/bin/pear \
        /usr/local/bin/peardev /usr/local/bin/pecl /usr/local/bin/phar /usr/local/bin/phar.phar
COPY --from=production-dependencies /app/vendor/ vendor/
COPY src/ src/
COPY public/ public/
COPY docs/openapi.yaml docs/openapi.yaml
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY --chmod=755 docker/start.sh /usr/local/bin/start-app
ENV PORT=8080
EXPOSE 8080
CMD ["/usr/local/bin/start-app"]
