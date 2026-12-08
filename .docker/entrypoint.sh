#!/usr/bin/env bash
set -e

PORT="${PORT:-80}"

if [ -f /etc/apache2/ports.conf ]; then
    sed -ri "s/^Listen [0-9]+/Listen ${PORT}/" /etc/apache2/ports.conf
fi

if [ -f /etc/apache2/sites-available/000-default.conf ]; then
    sed -ri "s/<VirtualHost \*:[0-9]+>/<VirtualHost *:${PORT}>/" /etc/apache2/sites-available/000-default.conf
fi

mkdir -p \
    /var/www/html/public/uploads/products \
    /var/www/html/public/uploads/sell \
    /var/www/html/public/assets/uploads/avatars \
    /var/www/html/public/assets/uploads/banners \
    /var/www/html/public/assets/uploads/events \
    /var/www/html/public/assets/uploads/sell \
    /var/www/html/logs
chown -R www-data:www-data /var/www/html/public/uploads /var/www/html/public/assets/uploads /var/www/html/logs

exec apache2-foreground
