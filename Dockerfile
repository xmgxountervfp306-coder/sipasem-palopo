FROM php:8.3-cli

RUN apt-get update && apt-get install -y \
    git unzip libzip-dev libsqlite3-dev nodejs npm \
    && docker-php-ext-install zip pdo_sqlite

COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

WORKDIR /app
COPY . .

RUN composer install --no-dev --optimize-autoloader
RUN npm install && npm run build

RUN mkdir -p database && touch database/database.sqlite

EXPOSE 8000
CMD php artisan migrate --force --seed && php artisan serve --host=0.0.0.0 --port=${PORT:-8000}