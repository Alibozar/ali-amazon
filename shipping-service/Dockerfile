FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json .
RUN composer install --no-interaction --no-dev --prefer-dist
FROM php:8.3-cli-alpine
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY --from=vendor /app/vendor ./vendor
COPY . .
EXPOSE 8104
CMD ["php", "-S", "0.0.0.0:8104", "-t", "public"]
