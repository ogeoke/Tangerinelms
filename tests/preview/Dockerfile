FROM composer:2 AS deps
RUN mkdir /opt/doctrine && cd /opt/doctrine && composer require --no-interaction doctrine/orm:2.17.1 doctrine/dbal:3.7.2

FROM php:8.3-cli
RUN docker-php-ext-install mysqli
COPY --from=deps /opt/doctrine /opt/doctrine
ENV DOCTRINE_AUTOLOAD=/opt/doctrine/vendor/autoload.php PHP_CLI_SERVER_WORKERS=6
WORKDIR /app
