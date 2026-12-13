# syntax=docker/dockerfile:1
#
# Serveur web de PRODUCTION : Caddy, point d'entrée unique sur Internet (ports 80 et 443).
# - HTTPS automatique (certificat Let's Encrypt obtenu et renouvelé par Caddy) ;
# - sert directement les fichiers statiques (assets Vite) et transmet le reste à PHP-FPM (service app).
# Les fichiers publics viennent de l'image de l'application (contexte « app » de compose.prod.yml) :
# les mêmes assets compilés, sans les reconstruire une seconde fois.
FROM caddy:2-alpine

COPY docker/prod/web/Caddyfile /etc/caddy/Caddyfile
COPY --from=app /var/www/html/public /var/www/html/public
