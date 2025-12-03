FROM php:8.3-fpm

# Install required extensions and tools
RUN apt-get update && apt-get install -y \
    curl \
    libzip-dev \
    libpq-dev \
    zip \
    unzip \
    && docker-php-ext-install pdo pdo_pgsql zip

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Create working directory
WORKDIR /var/www/html

# Copy application files
COPY app/ /var/www/html/

# Copy init.sql for schema check (outside web root for security)
COPY init.sql /var/www/init.sql

# Copy custom PHP configuration
COPY php/custom.ini /usr/local/etc/php/conf.d/custom.ini

# Set proper permissions
RUN chown -R www-data:www-data /var/www/html

CMD ["php-fpm"]
