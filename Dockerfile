FROM composer:2 AS composer-bin
FROM php:8.4-apache AS base
RUN apt-get update \
    && apt-get install -y --no-install-recommends git libicu-dev unzip \
    && docker-php-ext-install -j"$(nproc)" intl pdo_mysql opcache \
    && apt-get purge -y libicu-dev icu-devtools \
    && rm -rf /var/lib/apt/lists/* \
    && a2enmod rewrite headers \
    && mv "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"
COPY --from=composer-bin /usr/bin/composer /usr/local/bin/composer
WORKDIR /app

FROM base AS testing
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-scripts \
    && composer check-platform-reqs
COPY src/ src/

FROM base AS production
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --prefer-dist --no-scripts --no-autoloader
COPY src/ src/
COPY public/ public/
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY docker/php.ini /usr/local/etc/php/conf.d/app.ini
COPY docker/start.sh /usr/local/bin/start-app
RUN composer dump-autoload --no-dev --optimize && chmod +x /usr/local/bin/start-app
ENV PORT=8080
EXPOSE 8080
CMD ["/usr/local/bin/start-app"]
