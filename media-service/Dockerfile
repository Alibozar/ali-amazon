FROM php:8.3-cli-alpine
RUN apk add --no-cache file && docker-php-ext-install pdo_mysql
WORKDIR /app
COPY . .
RUN mkdir -p /var/lib/alibozar-media && chown -R www-data:www-data /var/lib/alibozar-media
EXPOSE 8100
CMD ["php","-S","0.0.0.0:8100","-t","public"]
