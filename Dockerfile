FROM php:8.3-apache

# Create a new non-root user and group
RUN groupadd -r tang365 && useradd -r -g tang365 lmsuser

# Install system dependencies
RUN apt-get update && apt-get install -y \
    apt-transport-https \
    gnupg2 \
    libfreetype6-dev \
    libjpeg62-turbo-dev \
    libpng-dev \
    libldap2-dev \
    unixodbc-dev \
    freetds-dev \
    libssl-dev \
    libonig-dev \
    odbcinst1debian2 \
    odbcinst \
    curl \
    lsb-release \
    && apt-get clean

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install -j$(nproc) \
    gd \
    mbstring \
    pdo \
    ldap \
    pdo_mysql \
    mysqli

# Setup for DB
RUN docker-php-ext-configure mysqli --with-mysqli \
    && docker-php-ext-install -j$(nproc) mysqli

RUN apt-get update && apt-get install -y unixodbc-dev \
    && docker-php-ext-configure pdo_odbc --with-pdo-odbc=unixODBC,/usr \
    && docker-php-ext-install -j$(nproc) pdo_odbc

RUN curl https://packages.microsoft.com/keys/microsoft.asc | apt-key add - \
    && curl https://packages.microsoft.com/config/debian/10/prod.list > /etc/apt/sources.list.d/mssql-release.list \
    && apt-get update && ACCEPT_EULA=Y apt-get install -y msodbcsql17 \
    && apt-get clean

# Install and enable sqlsrv and pdo_sqlsrv
RUN pecl install sqlsrv pdo_sqlsrv \
    && docker-php-ext-enable sqlsrv pdo_sqlsrv

RUN docker-php-ext-enable mysqli pdo_mysql

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Set php.ini values for upload size and post max size to be at 2 Gb each
RUN echo "upload_max_filesize = 2G" >> /usr/local/etc/php/php.ini \
    && echo "post_max_size = 2G" >> /usr/local/etc/php/php.ini

# Set working directory and copy source code
WORKDIR /var/www/html
COPY . /var/www/html
RUN chown -R www-data:www-data /var/www/html

EXPOSE 80

CMD ["apache2-foreground"]
