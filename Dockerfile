FROM node:22-alpine AS assets
WORKDIR /app
COPY package.json package-lock.json vite.config.js ./
RUN npm ci --ignore-scripts
COPY resources resources
COPY public public
COPY scripts scripts
RUN node scripts/fetch-fonts.mjs
RUN npm run build

FROM php:8.4-cli
RUN apt-get update && apt-get install -y --no-install-recommends git unzip libzip-dev libpng-dev libonig-dev libxml2-dev libsqlite3-dev \
 && docker-php-ext-install zip gd mbstring xml bcmath pdo_sqlite \
 && rm -rf /var/lib/apt/lists/*
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --optimize-autoloader --no-interaction --no-scripts
COPY . .
COPY --from=assets /app/public/build public/build
COPY --from=assets /app/public/fonts public/fonts
RUN rm -f bootstrap/cache/*.php; \
    cp -n .env.example .env; \
    mkdir -p storage/app/public storage/framework/cache storage/framework/sessions storage/framework/views bootstrap/cache database; \
    php artisan package:discover --ansi; \
    chmod -R 777 storage bootstrap/cache database
EXPOSE 10000
CMD ["sh","start.sh"]
