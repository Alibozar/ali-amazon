FROM composer:2 AS composer
WORKDIR /app
COPY composer.json composer.json
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

FROM php:8.2-cli-alpine
RUN docker-php-ext-install pdo pdo_mysql
WORKDIR /app
COPY . .
COPY --from=composer /app/vendor ./vendor
EXPOSE 8085
CMD ["php", "-S", "0.0.0.0:8085", "public/index.php"]
