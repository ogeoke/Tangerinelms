# Throwaway DEMO of the Tangerine365 LMS with the AI features, for Railway (or any Docker host).
# Invented data only and a pretend AI service built into the image: nothing here talks to a real AI company or a real customer.
FROM php:8.3-apache

RUN apt-get update && apt-get install -y --no-install-recommends git unzip curl ca-certificates \
        libzip-dev libpng-dev libjpeg-dev libfreetype6-dev libicu-dev \
    && docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j2 mysqli zip gd intl opcache \
    && (a2dismod -f mpm_event mpm_worker || true) && a2enmod mpm_prefork rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Doctrine is only used once, to write the table definitions at first start (the LMS has no installer in this repository)
RUN curl -sS https://getcomposer.org/installer | php -- --install-dir=/usr/local/bin --filename=composer \
    && mkdir -p /opt/doctrine && cd /opt/doctrine \
    && composer require --no-interaction --no-progress doctrine/orm:2.17.1 doctrine/dbal:3.7.2 "doctrine/annotations:^2.0" "symfony/cache:^7.4" \
    && composer clear-cache
ENV DOCTRINE_AUTOLOAD=/opt/doctrine/vendor/autoload.php

COPY . /var/www/html
WORKDIR /var/www/html
RUN printf 'memory_limit=512M\nupload_max_filesize=64M\npost_max_size=64M\nmax_execution_time=120\nexpose_php=Off\n' > /usr/local/etc/php/conf.d/demo.ini \
    && printf '<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\n' > /etc/apache2/conf-available/demo.conf \
    && a2enconf demo \
    && apache2ctl -t \
    && sed -i 's/\r$//' demo/entrypoint.sh demo/*.sql && chmod +x demo/entrypoint.sh

EXPOSE 8080
CMD ["bash", "demo/entrypoint.sh"]
