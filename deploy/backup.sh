#!/bin/sh
# Sauvegarde de production (tâche n° 42) : base MySQL + photos des annonces + photos de litige.
# À lancer sur le serveur, par cron (voir docs/deploiement.md). Aucun secret ici : le mot de passe de la base
# est lu dans l'environnement du conteneur db.
#
#   deploy/backup.sh [dossier de destination]     (défaut : ~/backups)
set -eu

cd "$(dirname "$0")/.."
DEST="${1:-$HOME/backups}"
KEEP_DAYS="${KEEP_DAYS:-14}"
STAMP="$(date +%Y%m%d-%H%M%S)"
COMPOSE="docker compose -f compose.prod.yml"

# Les sauvegardes contiennent des données personnelles : lisibles par leur propriétaire seulement
umask 077
mkdir -p "$DEST"

# Écriture dans des fichiers .partial, renommés à la fin : un fichier sans .partial est toujours complet
trap 'rm -f "$DEST"/*.partial' EXIT

# --single-transaction : copie cohérente sans bloquer le site
$COMPOSE exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" exec mysqldump -u root --single-transaction --no-tablespaces --routines "$MYSQL_DATABASE"' > "$DEST/db-$STAMP.sql.partial"
gzip -c "$DEST/db-$STAMP.sql.partial" > "$DEST/db-$STAMP.sql.gz.partial"
gzip -t "$DEST/db-$STAMP.sql.gz.partial"

$COMPOSE exec -T app tar -C storage/app -czf - public private > "$DEST/files-$STAMP.tar.gz.partial"
gzip -t "$DEST/files-$STAMP.tar.gz.partial"

mv "$DEST/db-$STAMP.sql.gz.partial" "$DEST/db-$STAMP.sql.gz"
mv "$DEST/files-$STAMP.tar.gz.partial" "$DEST/files-$STAMP.tar.gz"

# Les anciennes ne sont supprimées qu'après une sauvegarde réussie
find "$DEST" -maxdepth 1 \( -name 'db-*.sql.gz' -o -name 'files-*.tar.gz' \) -mtime +"$KEEP_DAYS" -delete

echo "Sauvegarde $STAMP terminée dans $DEST"
