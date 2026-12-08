FROM php:8.3-apache

# Install system dependencies
RUN apt-get update && apt-get install -y \
    libpng-dev \
    libjpeg-dev \
    libfreetype6-dev \
    libzip-dev \
    libicu-dev \
    libsodium-dev \
    libxml2-dev \
    zip \
    unzip \
    git \
    curl \
    && rm -rf /var/lib/apt/lists/*

# Install PHP extensions
RUN docker-php-ext-configure gd --with-freetype --with-jpeg \
    && docker-php-ext-install pdo_mysql gd bcmath zip intl sodium soap

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Enable Apache modules
RUN a2enmod rewrite headers expires deflate

# Copy Apache virtual host & custom php.ini
COPY .docker/apache/000-default.conf /etc/apache2/sites-available/000-default.conf
COPY .docker/php/php.ini /usr/local/etc/php/conf.d/custom.ini

# Set working directory
WORKDIR /var/www/html

# Install PHP dependencies
COPY composer.json composer.lock /var/www/html/
RUN composer install --no-dev --prefer-dist --no-interaction --optimize-autoloader

# Copy project files
COPY . /var/www/html/

# Copy and configure container entrypoint
COPY .docker/entrypoint.sh /usr/local/bin/entrypoint.sh
RUN sed -i 's/\r$//' /usr/local/bin/entrypoint.sh && chmod +x /usr/local/bin/entrypoint.sh

# Ensure writable directories and permissions
RUN mkdir -p \
        /var/www/html/public/uploads/products \
        /var/www/html/public/uploads/sell \
        /var/www/html/public/assets/uploads/avatars \
        /var/www/html/public/assets/uploads/banners \
        /var/www/html/public/assets/uploads/events \
        /var/www/html/public/assets/uploads/sell \
        /var/www/html/logs \
    && chown -R www-data:www-data /var/www/html

# Default container environment variables
ENV BASE_URL=/
ENV PORT=80

# Expose port 80
EXPOSE 80

HEALTHCHECK --interval=30s --timeout=5s --start-period=15s --retries=3 \
    CMD curl -fsS http://127.0.0.1:${PORT}/health.php || exit 1

ENTRYPOINT ["/usr/local/bin/entrypoint.sh"]
