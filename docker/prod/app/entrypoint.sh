#!/bin/sh
# Démarrage d'un conteneur de production (app, queue ou scheduler).
# Les caches Laravel sont construits ICI, au démarrage, et pas dans l'image : ils contiennent la configuration,
# donc les secrets du .env, qui ne doivent jamais être figés dans une image.
set -e

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# Les migrations ne sont lancées que par le service app (PHP-FPM) : queue et scheduler attendent qu'il soit prêt
if [ "$1" = "php-fpm" ]; then
    php artisan migrate --force
fi

exec "$@"
