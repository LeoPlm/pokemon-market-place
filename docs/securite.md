# Sécurité : audit et protections

Audit de la tâche n° 39, au 10/12/2026. Pour chaque risque : ce qui le provoque, comment le projet s'en protège, où le trouver dans le code, et le test qui le prouve. C'est le support de la partie « Sécurité » de la soutenance (CSRF, injection SQL, XSS, secrets).

Tests transverses : `tests/Feature/Security/SecurityTest.php`. Les autres protections sont testées avec leur fonctionnalité.

## 1. CSRF (Cross-Site Request Forgery)

**Le risque.** Un site malveillant fait envoyer au navigateur de la victime une requête vers la marketplace (formulaire caché, `fetch`). Le navigateur y joint le cookie de session : sans protection, la requête passe au nom de la victime (acheter, changer d'email…).

**La protection.**
- Toutes les routes web passent par le middleware `ValidateCsrfToken` (groupe `web`). Chaque formulaire porte un jeton secret lié à la session (`@csrf`), qu'un site tiers ne peut pas lire. Livewire envoie ce jeton à chaque requête.
- Cookie de session `SameSite=Lax` (`config/session.php`), `HttpOnly`, et `Secure` en production (`SESSION_SECURE_COOKIE=true`, voir [deploiement.md](deploiement.md)).
- Seules exceptions, sans cookie donc sans CSRF possible :
  - le **webhook Stripe** (`POST /api/webhooks/stripe`), authentifié par la **signature** `Stripe-Signature` (HMAC avec `STRIPE_WEBHOOK_SECRET`) ;
  - l'**API v1**, authentifiée par jeton `Authorization: Bearer`, qu'un site tiers ne peut pas faire envoyer par le navigateur.

**Tests.**
- `SecurityTest` : le groupe `web` contient `ValidateCsrfToken`, et toute route d'écriture hors de ce groupe est sous `api/`.
- `StripeWebhookTest` : signature absente, fausse ou contenu modifié → 400, rien n'est enregistré.

## 2. Injection SQL

**Le risque.** Une saisie concaténée dans une requête SQL en change le sens, par exemple `' OR 1=1 --` ou `; DROP TABLE`.

**La protection.**
- Toutes les requêtes passent par Eloquent ou le Query Builder, avec des **paramètres liés** (requêtes préparées PDO) : la saisie n'est jamais du SQL.
- Les noms de colonnes et les sens de tri ne peuvent pas être liés. Ils viennent d'une **liste blanche** :
  - `ListingSearch::SORTS` pour les tris ;
  - les Enums PHP pour les filtres (état, édition, langue, rareté, statut). Une valeur inconnue est ignorée.
- Recherche texte : `%` et `_` sont échappés (`Card::scopeSearch`), puis la valeur passe en paramètre.
- Audit : les `selectRaw`, `orderByRaw` et `DB::raw` du projet sont listés ci-dessous. Tous ne contiennent que des constantes écrites dans le code :

  | Fichier | Expression |
  |---|---|
  | `Api/V1/CatalogController` | `CAST(number AS UNSIGNED)` |
  | `backoffice/dashboard` | `count(*)`, `sum(...)` |
  | `backoffice/support` | `status = 'open' desc` |
  | `listings/create` | `coalesce(name_fr, name)` |
  | `listings/mine` | `status, count(*)` |
  | `orders/sales` | `subtotal + shipping_fee` |

**Tests.**
- `ListingSearchTest`, `SearchPageTest` : valeurs hors liste blanche ignorées.
- `ApiV1Test` : `?sort=price;DROP TABLE listings&conditions[]=' OR 1=1 --` → 200, filtres ignorés, table intacte.

## 3. XSS (Cross-Site Scripting)

**Le risque.** Un utilisateur publie du HTML ou du JavaScript (`<script>`) dans une description, un message ou un pseudo. Le code s'exécute ensuite dans le navigateur des autres visiteurs : vol de session, actions à leur place.

**La protection.**
- Blade échappe tout ce qui est affiché avec `{{ }}` (`htmlspecialchars`). **Aucun `{!! !!}`** dans le projet. Les retours à la ligne des textes longs sont conservés en CSS (`whitespace-pre-line`), pas avec `nl2br` et `{!! !!}`.
- Contenus utilisateur (descriptions, messages, litiges, réclamations) : stockés et affichés en **texte brut**, jamais en HTML.
- Cookie de session `HttpOnly` : même en cas de XSS, JavaScript ne peut pas le lire.
- En-têtes : `X-Content-Type-Options: nosniff` (un fichier envoyé ne peut pas être interprété comme du HTML ou du JS) et une CSP limitée (voir §7).
- Photos ré-encodées en WebP côté serveur : un fichier piégé n'est jamais servi tel quel.

**Tests.** `ListingPageTest`, `MessagingTest`, `ListingCardTest`, `SearchPageTest` : un `<script>` saisi est affiché échappé.

## 4. Secrets

**Le risque.** Une clé Stripe, un mot de passe de base ou l'`APP_KEY` publiés dans le dépôt, une image Docker, Notion ou Trello. Quiconque les lit peut prendre la main sur les paiements, les données ou les sessions.

**La protection.**
- Tout secret vit dans le `.env`, **non versionné** (`.gitignore`). `.env.example` ne contient que des valeurs vides. Le code lit `config()`, jamais `env()` (audit : aucun `env()` hors de `config/`).
- Sur le serveur : `.env` en `chmod 600`. Dans la CI : secrets GitHub.
- Images Docker de production sans `.env` ni secret embarqué (`.dockerignore`), lancées en utilisateur non-root, code en lecture seule (voir [deploiement.md](deploiement.md)).
- Jetons d'API stockés en **empreinte SHA-256** uniquement, préfixés `pkm_` (repérables par les scanners de secrets), avec une expiration à 30 jours.
- Mots de passe hachés avec **bcrypt**. En production, un mot de passe présent dans une fuite connue est refusé (`Password::uncompromised()`).
- Audit du dépôt et de tout l'historique Git :
  - aucune clé `sk_`, `pk_`, `whsec_`, AWS ou clé privée ;
  - aucun `.env` committé.

**Tests.**
- `SecurityTest` : `/.env`, `/composer.json` et les logs ne sont pas servis ; le mot de passe n'est jamais sérialisé.
- `ApiV1Test` : le jeton n'est pas stocké en clair.

## 5. Contrôle d'accès

**Le risque.** Un utilisateur lit ou modifie ce qui ne lui appartient pas, en changeant un id dans l'URL (IDOR), ou en ajoutant un champ `role=admin` à un formulaire (mass assignment).

**La protection.**
- **Policies** sur chaque ressource : `ListingPolicy`, `OrderPolicy`, `ConversationPolicy`, `DisputePolicy`, `UserPolicy`. Elles sont vérifiées côté serveur dans chaque action Livewire et chaque contrôleur.
- Gate `access-backoffice` : back-office réservé aux modérateurs et administrateurs non suspendus.
- Pour une ressource interdite, l'API répond 404 plutôt que 403 : elle ne révèle pas que la ressource existe.
- Propriétés Livewire sensibles en `#[Locked]` : le navigateur ne peut pas changer l'id d'une commande ou d'un litige.
- `$fillable` restrictifs : `role`, `suspended_at`, les champs Stripe, `status`, `seller_id` ne se remplissent jamais depuis un formulaire. `Order` n'a aucun champ remplissable.
- Fichiers privés (photos de litige) sur le disque `local`, hors de `public/`. Ils ne sont servis que par `DisputePhotoController` après vérification des droits. La route `storage/{path}` de Laravel est désactivée (`serve => false`).

**Tests.**
- `tests/Feature/Authorization/*` : matrice des droits du §4 d'AGENT.md.
- `BackofficeTest`, `DisputeTest`, `MessagingTest`, `ApiV1Test` : un tiers reçoit 403 ou 404.
- `SecurityTest` : mass assignment.

## 6. Paiement et intégrité métier

**Le risque.** Un acheteur modifie le prix envoyé par son navigateur, rejoue une confirmation de paiement, ou deux acheteurs paient la même carte.

**La protection.**
- Montants **toujours calculés côté serveur** (`OrderPricing::quote`), figés dans le paiement puis dans la commande. Aucun prix ne vient du client.
- Paiement validé **uniquement par le webhook signé** (RG-20), jamais par la redirection du navigateur.
- Webhooks **idempotents** : un événement déjà traité (table `stripe_events`) est ignoré.
- Concurrence : réservation des annonces sous verrou (`lockForUpdate`) dans une transaction. Les machines à états font des mises à jour conditionnelles : deux actions simultanées ne réussissent jamais toutes les deux.
- Appels Stripe avec **clés d'idempotence** (`payout-order-{id}`, `refund-order-{id}`) : un versement ou un remboursement n'est jamais fait deux fois.

**Tests.** `CheckoutTest`, `ProcessStripeEventTest`, `StripeWebhookTest`, `OrderLifecycleTest`, `ListingTransitionTest`, `OrderPricingTest`.

## 7. En-têtes HTTP et transport

Posés par `App\Http\Middleware\SecurityHeaders` sur toutes les réponses de Laravel, en dev comme en prod. Caddy pose les mêmes en prod (`docker/prod/web/Caddyfile`), y compris sur les fichiers qu'il sert seul.

| En-tête | Valeur | Contre |
|---|---|---|
| `Strict-Transport-Security` (Caddy, HTTPS) | `max-age=31536000` | Rétrogradation en HTTP, vol de cookie sur un Wi-Fi public |
| `X-Content-Type-Options` | `nosniff` | Un fichier envoyé interprété comme du script |
| `X-Frame-Options` + CSP `frame-ancestors 'none'` | `DENY` | Clickjacking : le site affiché dans une iframe invisible |
| CSP `base-uri 'self'; object-src 'none'` | | Détournement des liens relatifs, plugins |
| `Referrer-Policy` | `strict-origin-when-cross-origin` | Fuite des URL internes (id de commande) vers les sites tiers |
| `Permissions-Policy` | caméra, micro, géolocalisation… désactivés | Abus d'API du navigateur par un script injecté |

**Choix assumé.** La CSP ne restreint pas les scripts (`script-src`). Livewire et Alpine évaluent du JavaScript écrit dans les attributs, ce qu'une CSP stricte interdit. La défense contre le XSS reste l'échappement systématique (§3).

Transport :
- HTTPS obligatoire : certificat Let's Encrypt automatique par Caddy, redirection HTTP → HTTPS ;
- en production, `URL::forceHttps()` pour tous les liens générés.

Caddy parle à PHP-FPM en FastCGI, sans proxy HTTP intermédiaire. Laravel n'a donc aucun en-tête `X-Forwarded-*` à croire (pas de `TrustProxies`), ce qui écarte les failles d'URL forgée par ces en-têtes.

**Tests.** `SecurityTest` : les en-têtes sont présents sur une page, l'API et une page 404.

## 8. Force brute et abus (rate limiting)

| Cible | Limite | Où |
|---|---|---|
| Connexion | 5 essais / minute par email + IP | `livewire/auth/login` |
| Inscription | 10 / heure par IP | `livewire/auth/register` |
| Mot de passe oublié | 1 email / minute par compte | `config/auth.php` (`throttle`) |
| Lien de vérification d'email | 6 / minute | `routes/auth.php` |
| Messages privés | 10 / minute par utilisateur (`MESSAGES_PER_MINUTE`) | `SendMessage` |
| Fil d'un litige | même quota que les messages | `livewire/disputes/show` |
| Formulaire SAV | 3 / minute + champ piège (honeypot) | `livewire/support/contact` |
| API v1 | 60 / minute par jeton ou IP | `throttle:api` |
| Création de jeton d'API | 5 / minute par IP | `throttle:api-login` |
| Envoi de fichiers Livewire | 60 / minute | `config/livewire.php` (défaut) |

Commentaires et signalements (tâches 30 et 32, pas encore livrées) : à limiter de la même façon.

## 9. Fichiers envoyés (RG-08)

- Validation côté serveur :
  - `image` + `mimes:jpeg,png,webp` : type MIME **réel**, lu dans le contenu du fichier, pas l'extension annoncée ;
  - `max:5120` : 5 Mo au plus.
- Photos d'annonce **ré-encodées en WebP**, avec un nom aléatoire (UUID) : aucun nom ni contenu d'origine n'est conservé (`ListingPhotoStorage`).
- Photos de litige : nom généré, disque privé, servies par un contrôleur qui vérifie les droits.

**Tests.** `CreateListingTest` (PDF refusé, poids, nombre), `DisputeTest`.

## 10. Dépendances

`composer audit` et `npm audit` le 10/12/2026 :
- **Composer** : 22 avis corrigés par mise à jour dans les mêmes versions majeures :
  - `laravel/framework` 12.73 → 12.77 (dont deux « high » : déni de service par JSON et par nombre en notation exponentielle) ;
  - `symfony/*` 7.4.26 (URL forgées, STARTTLS du mailer) ;
  - `guzzlehttp/guzzle` 7.18, `nesbot/carbon` 3.15.2.

  Résultat : **aucun avis restant**.
- **npm** : `npm audit fix` a corrigé les avis critiques et « high ». Il reste 6 avis « moderate » dans `glob` et `minimatch`. Ils ne viennent que de l'outillage de formatage (`@shufo/prettier-plugin-blade`), qui n'est jamais livré : l'image de production ne contient que les assets compilés.

À relancer avant la mise en production : `composer audit` et `npm audit --omit=dev`.

## 11. Garde-fous de production

- `APP_DEBUG=false` : les erreurs n'affichent ni la trace ni les variables d'environnement.
- `LOG_LEVEL=warning` en production.
- `DB::prohibitDestructiveCommands()` : `migrate:fresh`, `db:wipe` et `migrate:reset` refusent de s'exécuter en production.
- Conteneurs en utilisateur non-root, code en lecture seule, base de données non exposée sur Internet (réseau Docker interne).
