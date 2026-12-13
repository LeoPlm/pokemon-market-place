# Base de données de PRODUCTION : MySQL 8.4 (décidé le 19/11/2026), en utf8mb4.
# Pas de port publié (voir compose.prod.yml) : seule l'application la joint, par le réseau interne de Docker.
FROM mysql:8.4

COPY docker/prod/db/my.cnf /etc/mysql/conf.d/zz-app.cnf
