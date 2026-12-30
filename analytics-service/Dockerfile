FROM php:8.3-cli-alpine
RUN docker-php-ext-install pdo_mysql
WORKDIR /app
COPY . .
EXPOSE 8105
CMD ["php","-S","0.0.0.0:8105","-t","public"]
