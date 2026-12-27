FROM composer:2 AS composer

FROM php:8.5.12-apache

ENV APP_ENV=prod APP_DEBUG=0 PORT=10000 \
    CORS_ALLOW_ORIGIN='^https://[a-z0-9-]+\.netlify\.app$'

RUN apt-get update \
    && apt-get install -y --no-install-recommends libjpeg62-turbo-dev libpng-dev libwebp-dev libavif-dev libzip-dev unzip \
    && docker-php-ext-configure gd --with-jpeg --with-webp --with-avif \
    && docker-php-ext-install -j"$(nproc)" gd pdo_mysql zip \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY --from=composer /usr/bin/composer /usr/local/bin/composer
COPY . .
RUN cp .env.example .env \
    && composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader --no-scripts \
    && php bin/console assets:install public --no-interaction \
    && mkdir -p var public/uploads \
    && chown -R www-data:www-data var public/uploads \
    && mv docker/render/ports.conf /etc/apache2/ports.conf \
    && mv docker/render/site.conf /etc/apache2/sites-available/000-default.conf \
    && apache2ctl configtest

EXPOSE 10000
ENTRYPOINT ["docker-php-entrypoint", "sh", "/var/www/html/docker/render/start.sh"]
