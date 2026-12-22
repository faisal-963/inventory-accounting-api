# Local development image for the Inventory & Accounting API.
# Runs the app with PHP's built-in server via `php artisan serve` (not meant for production).
FROM php:8.4-cli

# git + unzip let Composer install packages from dist archives; pdo_mysql talks to the MySQL service.
# pdo_sqlite ships with the official image, so the test suite (SQLite in-memory) also runs here.
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && docker-php-ext-install pdo_mysql \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /var/www/html

# Install dependencies first so this layer is cached until composer.json / composer.lock change.
# Dev dependencies are included: the demo seeder uses model factories (Faker) and the image runs the tests.
COPY composer.json composer.lock ./
RUN composer install --no-interaction --prefer-dist --no-progress --no-scripts --no-autoloader

COPY . .
RUN mkdir -p storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache \
    && composer dump-autoload --optimize

EXPOSE 8000

CMD ["php", "artisan", "serve", "--host=0.0.0.0", "--port=8000"]
