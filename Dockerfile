FROM php:8.4-cli

RUN apt-get update && apt-get install -y \
        git curl unzip libpq-dev libzip-dev \
    && docker-php-ext-install pdo pdo_pgsql pcntl sockets zip \
    && rm -rf /var/lib/apt/lists/*

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

# Bootstrap fresh Laravel project
RUN composer create-project laravel/laravel . --prefer-dist --no-interaction

# Install runtime dependencies
RUN composer require \
        php-amqplib/php-amqplib:^3.7 \
        predis/predis:^2.2 \
    --no-interaction

RUN rm -f .env

# Overlay our application code
COPY src/ ./

RUN composer dump-autoload --optimize

COPY docker/entrypoint.sh /entrypoint.sh
RUN chmod +x /entrypoint.sh

EXPOSE 8000

ENTRYPOINT ["/entrypoint.sh"]
CMD ["serve"]
