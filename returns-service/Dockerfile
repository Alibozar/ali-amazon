FROM php:8.3-cli-alpine
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY . .
EXPOSE 8103
CMD ["php","-S","0.0.0.0:8103","-t","public"]
