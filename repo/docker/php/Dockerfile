FROM php:8.3-fpm-alpine

RUN apk add --no-cache \
        bash git curl unzip icu-dev oniguruma-dev libzip-dev mysql-client \
        autoconf gcc g++ make linux-headers \
    && docker-php-ext-install pdo_mysql bcmath intl mbstring zip opcache \
    && curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer

WORKDIR /var/www/html

# We do not COPY the source — it is bind-mounted at runtime by docker-compose.
# Tests run with dev dependencies, so the runtime/test entrypoint installs them on first boot.

COPY docker/php/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN chmod +x /usr/local/bin/entrypoint.sh

EXPOSE 9000
ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
CMD ["php-fpm"]
