# Données de démo

`php artisan db:seed` charge le catalogue, puis 10 membres, 44 annonces et 16 commandes (`database/seeders/DemoSeeder.php`). Les dates sont relatives au moment du chargement : **charger les données la veille ou le jour de la soutenance**, sinon les commandes en cours auront dépassé leurs délais.

## Comptes

Connexion avec `pseudo@example.com`. Mot de passe commun : `DEMO_PASSWORD` du `.env`. S'il est vide, c'est `password` en local ; en production, un mot de passe aléatoire est affiché une seule fois au chargement.

| Compte | Rôle | À montrer |
|---|---|---|
| `sacha_92` | Vendeur principal | Commande à expédier, litige en cours, ventes et solde, avis reçus, messages |
| `ondine_75` | Acheteuse et vendeuse | Litige ouvert, commande en attente d'expédition, conversation |
| `peter_31` | Acheteur | Colis à réceptionner, vendeur à noter |
| `giovanni_06` | Vendeur douteux | Annonce signalée deux fois, annonce masquée |
| `moderateur` | Modérateur | Signalements, litige à trancher, réclamation SAV, journal |
| `admin` | Administrateur | Tableau de bord, rôles |

Autres membres : `pierre_13`, `red_01`, `erika_69`, `aurore_59`.

Pas d'annonce « réservée » dans les données : une réservation dure 30 minutes. Elle se montre en lançant un vrai paiement.

## Faire fonctionner Stripe pendant la démo

Par défaut, les identifiants Stripe des commandes de démo sont fictifs : tout s'affiche, mais **confirmer une réception, annuler une vente ou trancher un litige échoue**, puisque Stripe ne connaît pas ces paiements. Pour que ces actions marchent en direct :

1. Renseigner les clés de **test** Stripe dans le `.env`.
2. Sur le site, créer un compte et l'activer comme vendeur (« Devenir vendeur », formulaire Stripe avec des données de test).
3. Copier l'identifiant `acct_…` de ce compte (tableau de bord Stripe, section Connect) dans `DEMO_STRIPE_ACCOUNT`.
4. Recharger les données (ci-dessous). Le seeder crée alors un vrai paiement de test pour chacune des trois commandes en cours, et donne ce compte Stripe à `sacha_92`.

Payer pendant la démo : carte `4242 4242 4242 4242`, date future, CVC quelconque.

## Recharger les données

⚠️ Efface toute la base.

- En local : `docker compose exec app php artisan migrate:fresh --seed`
- En production, `migrate:fresh` est bloqué volontairement. Faire une sauvegarde, puis :

```bash
C="docker compose -f compose.prod.yml"
deploy/backup.sh
$C stop web queue scheduler
$C exec -T db sh -c 'MYSQL_PWD="$MYSQL_ROOT_PASSWORD" mysql -u root -e "DROP DATABASE \`$MYSQL_DATABASE\`; CREATE DATABASE \`$MYSQL_DATABASE\`"'
$C up -d --force-recreate          # relance les migrations et relit le .env
$C exec app php artisan db:seed --force
```

Stripe garde ses clés d'idempotence 24 heures : pour rejouer les mêmes versements, attendre ce délai entre deux rechargements.

## Déroulé conseillé

1. **Visiteur** : accueil, recherche « dracaufeu », filtres, fiche annonce, profil de `sacha_92`.
2. **`peter_31`** : tableau de bord, confirmer la réception, noter le vendeur ; puis acheter une carte.
3. **`sacha_92`** : tableau de bord, expédier la commande, publier une annonce, répondre à un message.
4. **`moderateur`** : masquer l'annonce signalée de `giovanni_06`, trancher le litige.
5. **`admin`** : chiffres du mois, journal, changement de rôle.
