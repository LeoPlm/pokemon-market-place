# API REST v1

API JSON de la marketplace, sous le préfixe `/api/v1` (tâche n° 36). Elle donne accès en lecture au catalogue et aux annonces, et permet à un utilisateur de suivre et faire avancer ses commandes. REST uniquement : ni GraphQL ni WebSocket (consigne du sujet).

- Format : JSON, en entrée comme en sortie. Toutes les erreurs sont aussi en JSON, même sans en-tête `Accept`.
- Montants : en **centimes** (entiers, RG-09), avec une version lisible dans les champs `*_formatted` (« 15,00 € »).
- Dates : ISO 8601 (`2026-12-10T14:03:00+01:00`).
- Enums (état, édition, langue, statuts) : objet `{ "value": "like_new", "label": "Comme neuf" }`. Le filtrage utilise `value`.

Code : `routes/api.php`, `app/Http/Controllers/Api/V1`, `app/Http/Resources/V1`. Tests : `tests/Feature/Api/ApiV1Test.php`.

## Authentification

Jetons personnels **Laravel Sanctum**, envoyés dans l'en-tête `Authorization: Bearer <jeton>`. L'API n'utilise ni session ni cookie : un site tiers ne peut pas faire agir le navigateur de l'utilisateur à sa place, il n'y a donc pas de CSRF possible.

```http
POST /api/v1/tokens
Content-Type: application/json

{ "email": "ash@example.test", "password": "…", "device_name": "script-de-suivi" }
```

Réponse `201` :

```json
{
  "token": "1|pkm_9f3c…",
  "token_type": "Bearer",
  "expires_at": "2027-01-09T14:03:00+01:00",
  "user": { "id": 1, "username": "ash", "email": "ash@example.test", "email_verified": true, "role": "user", "suspended": false, "seller_account_active": false, "created_at": "…" }
}
```

- Le jeton n'est montré **qu'une fois**. La base ne garde que son empreinte SHA-256 (table `personal_access_tokens`).
- Préfixe `pkm_` : un jeton publié par erreur (dépôt Git…) est repéré par les scanners de secrets.
- Expiration : 30 jours (`SANCTUM_TOKEN_EXPIRATION`, en minutes).
- Mauvais identifiants : `422` avec le même message, que le compte existe ou non (pas d'énumération des comptes).
- Révocation : `DELETE /api/v1/tokens/current` → `204`.

## Limites de débit

| Route | Limite | Clé |
|---|---|---|
| Toute l'API v1 | 60 requêtes / minute (`API_PER_MINUTE`) | utilisateur du jeton, sinon adresse IP |
| `POST /tokens` | 5 tentatives / minute (`API_LOGIN_PER_MINUTE`) | adresse IP |

Au-delà : `429 Too Many Requests`, avec les en-têtes `Retry-After` et `X-RateLimit-Remaining`.

## Pagination

Les listes sont paginées (format des API Resources de Laravel) : `data`, `links` (`first`, `last`, `prev`, `next`) et `meta` (`current_page`, `last_page`, `per_page`, `total`). Paramètres `?page=` et `?per_page=` (20 par défaut, 50 au maximum).

## Routes

### Publiques

| Méthode | Route | Description |
|---|---|---|
| GET | `/sets` | Extensions Gen 1, par date de sortie, avec `cards_count` |
| GET | `/sets/{slug}` | Une extension (`base-set`, `jungle`…) |
| GET | `/cards` | Cartes du catalogue, paginées. Filtres : `q` (nom FR ou EN, ou extension), `set` (slug), `rarity` |
| GET | `/cards/{id}` | Une carte, avec `available_listings_count` |
| GET | `/listings` | Annonces **disponibles**, paginées. Mêmes filtres que la page de recherche (ci-dessous) |
| GET | `/listings/{id}` | Une annonce, avec ses photos. Masquée ou retirée : `404`, sauf pour son vendeur et l'équipe |

Filtres de `/listings` (toute valeur inconnue est ignorée, liste blanche de `App\Queries\ListingSearch`) :

| Paramètre | Valeurs |
|---|---|
| `q` | texte : nom de la carte ou de l'extension |
| `sets` | ids d'extensions, `?sets=1,2` ou `?sets[]=1&sets[]=2` |
| `rarities` | valeurs de `CardRarity` |
| `conditions` | `like_new`, `very_good`, `good`, `damaged` |
| `editions` | `first_edition`, `unlimited` |
| `languages` | `fr`, `en`, `de`, `it`, `es`, `ja`, `other` |
| `min_price`, `max_price` | en **euros** (`12.50`) |
| `graded` | `1` : cartes gradées seulement |
| `sort` | `recent` (défaut), `price_asc`, `price_desc` |

Le vendeur d'une annonce n'est exposé que par son pseudo : jamais son email, son nom ou son adresse.

### Avec jeton

| Méthode | Route | Description |
|---|---|---|
| GET | `/me` | Le compte du jeton |
| DELETE | `/tokens/current` | Révoque le jeton utilisé |
| GET | `/orders` | Mes achats ; `?as=seller` pour mes ventes ; filtre `status` (`paid`, `shipped`, `disputed`, `completed`, `refunded`) |
| GET | `/orders/{id}` | Une commande : son acheteur, son vendeur ou l'équipe. Sinon `404` |
| POST | `/orders/{id}/ship` | Le vendeur expédie (RG-21) : `{ "tracking_number": "LT123456789FR" }` |
| POST | `/orders/{id}/confirm-reception` | L'acheteur confirme la réception (RG-23) : fonds versés au vendeur (RG-24) |

Une commande renvoie ses montants figés à l'achat (`subtotal`, `shipping_fee`, `protection_fee`, `total`, `seller_payout`), son statut, son numéro de suivi, l'adresse de livraison (visible des deux parties seulement), ses annonces, ses dates et ses échéances (`shipping_deadline`, `auto_confirm_at`).

Les actions passent par les mêmes Policies (`OrderPolicy`) et les mêmes Actions (`ShipOrder`, `ConfirmReception`) que le site : les règles de gestion ne sont écrites qu'une fois.

```bash
curl -X POST https://<domaine>/api/v1/orders/42/ship \
  -H "Authorization: Bearer $TOKEN" -H "Content-Type: application/json" \
  -d '{"tracking_number": "LT123456789FR"}'
```

## Codes HTTP

| Code | Cas |
|---|---|
| `200` / `201` / `204` | Succès (lecture, jeton créé, jeton révoqué) |
| `401` | Jeton absent, invalide, expiré ou révoqué |
| `403` | Action refusée par la Policy (l'acheteur tente d'expédier, commande pas dans le bon statut…) |
| `404` | Ressource inexistante, **ou** que l'utilisateur n'a pas le droit de voir (on ne révèle pas qu'elle existe) |
| `409` | La commande a changé de statut entre-temps (machine à états) : action annulée |
| `422` | Données invalides : `{ "message": "…", "errors": { "champ": ["…"] } }` |
| `429` | Limite de débit atteinte |
| `503` | Stripe ne répond pas : rien n'a été modifié, réessayer plus tard |
