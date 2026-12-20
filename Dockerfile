FROM php:8.5-fpm AS php-base

RUN apt-get update && apt-get install -y --no-install-recommends \
    libpq-dev \
    libicu-dev \
    libzip-dev \
    libonig-dev \
    unzip \
    && docker-php-ext-install -j2 \
        pdo_pgsql \
        intl \
        zip \
        mbstring \
        bcmath \
        pcntl \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html

FROM php-base AS dependencies

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

COPY . .

RUN mkdir -p \
        storage/app/private \
        storage/app/public \
        storage/framework/cache/data \
        storage/framework/sessions \
        storage/framework/testing \
        storage/framework/views \
        storage/logs \
        bootstrap/cache \
    && composer install \
        --no-dev \
        --prefer-dist \
        --no-interaction \
        --optimize-autoloader

FROM node:22-bookworm-slim AS frontend

WORKDIR /app

COPY --from=dependencies /var/www/html /app

ARG VITE_REVERB_APP_KEY=livequake-local
ENV VITE_REVERB_APP_KEY=${VITE_REVERB_APP_KEY}

RUN npm ci && npm run build

FROM php-base AS app

COPY --from=dependencies /var/www/html /var/www/html
COPY --from=frontend /app/public /var/www/html/public

RUN chown -R www-data:www-data storage bootstrap/cache

EXPOSE 9000

CMD ["php-fpm"]

FROM nginx:alpine AS nginx

COPY --from=app /var/www/html/public /var/www/html/public

COPY docker/nginx/default.conf /etc/nginx/conf.d/default.conf

EXPOSE 80
