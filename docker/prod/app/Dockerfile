# syntax=docker/dockerfile:1
#
# Image de PRODUCTION de l'application Laravel (PHP-FPM). Utilisée par trois services du compose.prod.yml :
# app (PHP-FPM, derrière Caddy), queue (worker des emails et webhooks) et scheduler (tâches planifiées).
# Construite en plusieurs étapes : les outils de build (Composer, Node) ne sont pas dans l'image finale.
# Aucun secret dans l'image : la configuration (.env) est injectée à l'exécution par compose (env_file).

# 1. Dépendances PHP, sans les paquets de dev (Pest, Larastan, Pint…)
FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
# Les extensions PHP (gd, intl…) sont dans l'image finale, pas dans celle de Composer : on ne les vérifie pas ici
RUN composer install --no-dev --no-scripts --no-autoloader --no-interaction --prefer-dist --ignore-platform-req=ext-*
COPY . .
RUN composer dump-autoload --optimize --no-dev --no-scripts

# 2. Assets front (Vite + Tailwind). Le CSS importe celui de Flux depuis vendor/ : on reprend l'étape 1
FROM node:24-slim AS assets
WORKDIR /app
COPY package.json package-lock.json ./
RUN npm ci --no-audit --no-fund
COPY . .
COPY --from=vendor /app/vendor ./vendor
RUN npm run build

# 3. Image finale : PHP-FPM, le code, vendor/ et les assets compilés
FROM php:8.4-fpm AS app

COPY --from=mlocati/php-extension-installer:2 /usr/bin/install-php-extensions /usr/local/bin/
RUN install-php-extensions pdo_mysql intl zip gd bcmath pcntl exif opcache \
    # cgi-fcgi : pour le healthcheck qui interroge PHP-FPM directement
    && apt-get update && apt-get install -y --no-install-recommends libfcgi-bin \
    && rm -rf /var/lib/apt/lists/*

COPY docker/prod/app/php.ini /usr/local/etc/php/conf.d/zz-app.ini
COPY docker/prod/app/www.conf /usr/local/etc/php-fpm.d/zz-app.conf
COPY --chmod=755 docker/prod/app/entrypoint.sh /usr/local/bin/entrypoint

WORKDIR /var/www/html

# Le code appartient à root (non modifiable par PHP) ; seuls storage/ et bootstrap/cache/ sont accessibles en écriture
COPY . .
COPY --from=vendor /app/vendor ./vendor
COPY --from=assets /app/public/build ./public/build
RUN mkdir -p storage/app/public storage/app/private storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs \
    && ln -sfn ../storage/app/public public/storage \
    && chown -R www-data:www-data storage bootstrap/cache

# Utilisateur non-root : une faille dans l'application ne donne pas les droits root dans le conteneur
USER www-data

# Découverte des paquets Laravel (désactivée à l'étape 1, qui n'avait pas les extensions PHP)
RUN php artisan package:discover --ansi

EXPOSE 9000

HEALTHCHECK --interval=10s --timeout=3s --start-period=30s --retries=5 \
    CMD SCRIPT_NAME=/ping SCRIPT_FILENAME=/ping REQUEST_METHOD=GET cgi-fcgi -bind -connect 127.0.0.1:9000 | grep -q pong || exit 1

ENTRYPOINT ["entrypoint"]
CMD ["php-fpm"]
