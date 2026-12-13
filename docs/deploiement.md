# Déploiement

État au 07/12/2026 : **coquille HTTPS en ligne** (tâches 2, 7 et 8). Caddy sert une page statique ; la vraie application arrivera avec le Docker de prod (tâche 25) et la préprod (tâche 26).

- **URL** : https://pokemarket.duckdns.org
- **Certificat** : Let's Encrypt, obtenu et renouvelé automatiquement par Caddy (validité 90 jours)

## Infrastructure

| Élément | Choix |
|---|---|
| Serveur | VPS « VPS-START-2-S », Paris : 2 vCPU, 2 Go de RAM (+ 2 Go de swap), 30 Go de disque |
| Système | Ubuntu 24.04 LTS, fuseau Europe/Paris |
| Nom de domaine | Sous-domaine gratuit **DuckDNS** `pokemarket.duckdns.org` (enregistrement A vers l'IP du VPS) |
| Conteneurs | Docker Engine + Docker Compose (dépôt officiel Docker) |
| Reverse proxy / TLS | **Caddy 2** en conteneur : HTTPS automatique, redirection HTTP → HTTPS, HTTP/2 et HTTP/3 |

L'IP du VPS ne change pas : la mise à jour automatique de DuckDNS (script cron avec le token) est inutile. **Le token DuckDNS est un secret** : il ne figure ni dans le dépôt ni dans ce document.

## Sécurisation du serveur

| Mesure | Détail | Pourquoi |
|---|---|---|
| Utilisateur dédié | `jose` (groupes `sudo`, `docker`), connexion root interdite | Ne jamais travailler en root ; un compte compromis n'est pas directement root |
| SSH par clé uniquement | `/etc/ssh/sshd_config.d/00-hardening.conf` : `PasswordAuthentication no`, `KbdInteractiveAuthentication no`, `PermitRootLogin no` | Rend inutiles les attaques par dictionnaire de mots de passe. Le fichier commence par `00-` car sshd garde la **première** valeur lue : il passe avant `50-cloud-init.conf`, qui réactivait les mots de passe |
| Pare-feu ufw | Entrées refusées par défaut ; seuls 22 (SSH), 80 et 443 (TCP + UDP pour HTTP/3) sont ouverts | Réduire la surface d'attaque |
| fail2ban | Prison `sshd` : bannissement temporaire après plusieurs échecs de connexion | Freine le brute-force SSH (testé : une IP a bien été bannie pendant l'installation) |
| Mises à jour automatiques | `unattended-upgrades` activé (`/etc/apt/apt.conf.d/20auto-upgrades`) | Correctifs de sécurité appliqués sans intervention |

⚠️ **Docker contourne ufw** : un port publié par Docker (`ports:` dans le compose) est ouvert sur Internet même si ufw le bloque. En production, seuls les ports 80 et 443 de Caddy sont publiés. La base de données (3306) ne doit **jamais** être publiée : l'application la joint par le réseau interne de Docker.

## Fichiers

Dans le dépôt : `deploy/coquille/` (copiés sur le serveur dans `/srv/pokemarket/`).

| Fichier | Rôle |
|---|---|
| `compose.yml` | Service `caddy` : ports 80/443, volumes `caddy_data` (certificats) et `caddy_config` |
| `Caddyfile` | Domaine, page statique, compression, en-têtes de sécurité (HSTS, nosniff, X-Frame-Options) |
| `site/index.html` | Page « bientôt en ligne » |

Le volume `caddy_data` est indispensable : sans lui, chaque redémarrage redemanderait un certificat et Let's Encrypt bloquerait le domaine (limites de fréquence).

## Se connecter

Clé SSH dédiée : `~/.ssh/id_ed25519_vps` (jamais partagée, jamais versionnée). Avec l'entrée `Host pokemarket` dans `~/.ssh/config` :

```bash
ssh jose@pokemarket
```

Pour donner l'accès à un autre membre de l'équipe : ajouter **sa clé publique** dans `/home/jose/.ssh/authorized_keys` (ou créer un utilisateur pour lui), jamais partager la clé privée.

## Mettre à jour la coquille

```bash
# depuis le dépôt, sur sa machine
scp -r deploy/coquille/compose.yml deploy/coquille/Caddyfile deploy/coquille/site jose@pokemarket:/srv/pokemarket/
# sur le serveur
ssh jose@pokemarket
cd /srv/pokemarket
docker compose up -d                       # (re)démarre si compose.yml a changé
docker compose exec caddy caddy reload --config /etc/caddy/Caddyfile   # recharge le Caddyfile sans coupure
docker compose logs -f caddy               # en cas de problème (souvent : DNS ou port fermé)
```

## Vérifier

```bash
curl -I http://pokemarket.duckdns.org      # 308 vers https
curl -I https://pokemarket.duckdns.org     # HTTP/2 200
```

Test externe du certificat : https://www.ssllabs.com/ssltest/ (domaine `pokemarket.duckdns.org`).

## Docker de production (tâche 25)

Fichiers dans le dépôt : [compose.prod.yml](../compose.prod.yml) et le dossier [docker/prod](../docker/prod), **un Dockerfile par service**.

| Service | Image | Rôle |
|---|---|---|
| `web` | `docker/prod/web/Dockerfile` (Caddy 2) | Seul service exposé (80, 443, 443/udp). HTTPS automatique, en-têtes de sécurité, sert les assets et les photos, passe le reste à PHP-FPM |
| `app` | `docker/prod/app/Dockerfile` (PHP 8.4-FPM) | L'application Laravel. Lance les migrations à son démarrage |
| `queue` | même image que `app` | `queue:work` : emails, webhooks Stripe |
| `scheduler` | même image que `app` | `schedule:work` : libération des réservations (RG-19), annulation à J+5 (RG-21), confirmation à J+7 (RG-23) |
| `db` | `docker/prod/db/Dockerfile` (MySQL 8.4) | Base de données, **aucun port publié** |

Choix à savoir justifier :

- **Build en plusieurs étapes** : Composer (`--no-dev`) puis Node (`npm run build`) dans des étapes intermédiaires ; l'image finale ne contient ni Composer, ni Node, ni les paquets de dev (Pest, Larastan…), ni les tests.
- **Aucun secret dans les images** : `.dockerignore` exclut `.env`. La configuration est injectée au démarrage (`env_file: .env`), et les caches Laravel (`config:cache`, `route:cache`, `view:cache`) sont construits par `docker/prod/app/entrypoint.sh` au démarrage du conteneur, pas dans l'image, puisque le cache de configuration contient les secrets.
- **Utilisateur non-root** (`www-data`) ; le code appartient à root et n'est pas modifiable par PHP, seuls `storage/` et `bootstrap/cache/` sont accessibles en écriture.
- **OPcache sans revérification des fichiers** (`validate_timestamps=0`) : le code ne change pas dans un conteneur.
- **Volumes persistants** :
  - `db_data` : la base ;
  - `storage_public` : photos des annonces, partagé en lecture seule avec Caddy ;
  - `storage_private` : photos de litige (disque `local`), jamais servies par Caddy ;
  - `storage_logs` ;
  - `caddy_data` : certificats.

  La base et les deux volumes de photos sont sauvegardés par `deploy/backup.sh` (voir « Sauvegardes »).
- **Logs Docker en rotation** : 5 fichiers de 10 Mo par conteneur au plus, pour ne pas remplir le disque du VPS.
- **Arrêt propre du worker** (`stop_grace_period: 60s`) : à un redéploiement, la tâche en cours (webhook Stripe, remboursement) se termine avant l'arrêt.
- **En-têtes de sécurité** posés par Caddy (HSTS en plus) et par Laravel : voir [securite.md](securite.md).
- **`restart: unless-stopped`** et **healthchecks** (MySQL, PHP-FPM via `/ping`) : `app` attend que la base réponde, `web`, `queue` et `scheduler` attendent que `app` soit prêt (migrations faites).
- La CI construit les images à chaque PR qui touche Docker ou les dépendances (`.github/workflows/docker.yml`).

### Mettre en ligne (préprod, tâche 26)

Sur le serveur, dans un dossier contenant le dépôt (`git clone`, puis `git pull` pour mettre à jour) :

1. Arrêter la coquille, qui occupe les ports 80 et 443 : `cd /srv/pokemarket && docker compose down` (garder son volume `caddy_data` n'est pas nécessaire : Caddy redemandera un certificat une fois).
2. Créer le `.env` **sur le serveur uniquement**, à partir de `.env.example`, avec au minimum :
   - `APP_ENV=production`, `APP_DEBUG=false`, `APP_URL=https://pokemarket.duckdns.org`, `APP_KEY=` (générer avec `docker compose -f compose.prod.yml run --rm app php artisan key:generate --show`) ;
   - `SITE_DOMAIN=pokemarket.duckdns.org` (domaine du certificat de Caddy) ;
   - `DB_HOST=db` et des mots de passe forts pour `DB_PASSWORD` et `DB_ROOT_PASSWORD` ;
   - `LOG_CHANNEL=stderr` (logs lisibles avec `docker compose logs`) et `LOG_LEVEL=warning` ;
   - `SESSION_SECURE_COOKIE=true` (cookie de session envoyé seulement en HTTPS, voir [securite.md](securite.md)) ;
   - SMTP réel (`MAIL_HOST`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`) ;
   - clés Stripe de test et `STRIPE_WEBHOOK_SECRET` du webhook déclaré dans le tableau de bord Stripe (`https://pokemarket.duckdns.org/api/webhooks/stripe`, voir [paiement-stripe.md](paiement-stripe.md)).
3. `chmod 600 .env`, puis `docker compose -f compose.prod.yml up -d --build`.
4. Catalogue et données de démo : `docker compose -f compose.prod.yml exec app php artisan db:seed --force` (définir `DEMO_PASSWORD` avant, ou noter le mot de passe affiché ; comptes et Stripe dans [demo.md](demo.md)).
5. Vérifier : `docker compose -f compose.prod.yml ps` (tout « healthy » ou « Up »), `curl -I https://pokemarket.duckdns.org/up`.

Mise à jour : `git pull && docker compose -f compose.prod.yml up -d --build` (les migrations passent au redémarrage d'`app`).

Tester la prod sur sa machine : `HTTP_PORT=8080 HTTPS_PORT=8443 docker compose -f compose.prod.yml up -d --build`, puis https://localhost:8443 (certificat local de Caddy, à accepter). Arrêter avec `down -v`.

## Sauvegardes (tâche 42)

`deploy/backup.sh` crée deux archives datées dans `~/backups` : la base (`db-….sql.gz`) et les photos (`files-….tar.gz`). Celles de plus de 14 jours sont supprimées (`KEEP_DAYS`). Les fichiers ne sont lisibles que par leur propriétaire.

Chaque nuit à 3 h 30, avec `crontab -e` sur le serveur (adapter le chemin du dépôt) :

```cron
30 3 * * * /home/jose/pokemon-market-place/deploy/backup.sh >> /home/jose/backup.log 2>&1
```

Une sauvegarde qui reste sur le serveur ne protège pas d'une panne du disque : en copier une sur sa machine chaque semaine, et avant la soutenance.

```bash
scp 'jose@pokemarket:backups/*-20261218-*' ~/sauvegardes/
```

**Restaurer** (remplace les données actuelles) :

```bash
C="docker compose -f compose.prod.yml"
gzip -dc ~/backups/db-DATE.sql.gz | $C exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root "$MYSQL_DATABASE"'
$C exec -T app tar -C storage/app -xzf - < ~/backups/files-DATE.tar.gz
```

Vérifié le 13/12/2026 sur une pile de production locale : sauvegarde complète, puis base restaurée avec toutes ses commandes.

## Disponibilité (tâche 42)

`.github/workflows/uptime.yml` interroge l'accueil deux fois par heure et vérifie que le certificat est encore valable 7 jours. Un échec envoie un email GitHub. L'accueil lit la base : une réponse correcte prouve que Caddy, PHP et MySQL fonctionnent.

## Prochaines étapes

1. **Mettre en ligne** (tâches 26 et 41) : suivre « Mettre en ligne » ci-dessus, puis installer le cron de sauvegarde.
2. Le site doit rester en ligne la semaine avant **et** la semaine après la soutenance : vérifier l'échéance de facturation du VPS.
