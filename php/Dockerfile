FROM php:8.3-fpm-alpine

RUN apk add --no-cache curl \
 && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www/html

COPY composer.json ./
RUN composer install --no-dev --no-interaction --optimize-autoloader

COPY public/ ./public/
COPY src/    ./src/
COPY config/ ./config/

EXPOSE 9000
CMD ["php-fpm"]
