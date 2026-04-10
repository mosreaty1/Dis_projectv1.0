FROM php:8.2-cli-alpine

WORKDIR /app

# System dependencies
RUN apk add --no-cache \
    postgresql-dev \
    oniguruma-dev \
    libxml2-dev \
    zip \
    unzip \
    curl

# PHP extensions
RUN docker-php-ext-install pdo pdo_pgsql pdo_mysql mbstring xml

# Composer
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

# Dependencies first (layer caching)
COPY composer.json composer.lock* ./
RUN composer install --no-dev --optimize-autoloader --no-scripts --no-interaction

# Application code
COPY . .

RUN mkdir -p storage/framework/{cache,sessions,views} storage/logs \
    && chmod -R 775 storage bootstrap/cache

RUN php artisan config:cache \
    && php artisan route:cache \
    && php artisan event:cache

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
