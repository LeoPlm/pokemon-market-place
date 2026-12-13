# Base de données : du MCD aux migrations Laravel

Ce document explique comment le MCD Looping (`MCD - projet marketplace pokemon.loo`, sur le Drive) a été traduit en tables MySQL, et pourquoi. Il sert de support pour défendre le schéma en soutenance.

- Migrations : [database/migrations/](../database/migrations/)
- Modèles Eloquent : [app/Models/](../app/Models/)
- Valeurs autorisées (statuts, états…) : [app/Enums/](../app/Enums/)
- Tests du schéma : [tests/Feature/Database/SchemaTest.php](../tests/Feature/Database/SchemaTest.php)

---

## 1. L'idée centrale du modèle

**On sépare la carte de référence (`Carte`) de l'annonce (`Annonce`).**

- `Carte` est le catalogue standardisé : « Dracaufeu, Base Set, n° 4, Rare Holo ». Il existe une seule ligne par carte, importée depuis l'API TCGdex (`php artisan catalog:import`).
- `Annonce` est un exemplaire physique mis en vente par un particulier, avec son état, son édition, sa langue, ses photos et son prix.

C'est ce qui résout le problème métier : sur Vinted ou Leboncoin, chaque vendeur décrit sa carte à sa façon. Ici, toute annonce pointe vers une fiche de référence commune. On peut donc filtrer par extension et par rareté, et comparer les prix d'une même carte.

---

## 2. Règles de passage MCD → MLD appliquées

| Cas dans le MCD | Traduction | Exemple |
|---|---|---|
| Association avec une cardinalité **1,1** d'un côté | Clé étrangère **NOT NULL** du côté 1,1 | Annonce 1,1 — *Publier* → `listings.seller_id` |
| Association avec une cardinalité **0,1** d'un côté | Clé étrangère **nullable** du côté 0,1 | Annonce 0,1 — *DONNER LIEU* → `listings.order_id` (nul tant que l'annonce n'est pas vendue) |
| Côté 0,1 / 1,1 vers une entité qui n'en a qu'**une au plus** | Clé étrangère + **UNIQUE** | Commande 0,1 — *NOTER* — Avis 1,1 → `reviews.order_id` unique |
| Association **réflexive** | Clé étrangère vers la même table | Commentaire *Répondre* → `comments.parent_id` |
| Contrainte **XT** (exclusion + totalité) | Contrainte `CHECK` | Signalement vise une annonce **ou** un commentaire |
| Association **n,n** | Table de liaison | Aucune dans ce MCD : pas de table pivot |

Il n'y a pas de table `order_items`. Dans le MCD, une annonce est un exemplaire unique, donc elle ne peut être achetée qu'une fois (Annonce 0,1). La commande est alors portée par l'annonce (`listings.order_id`). Le prix payé reste fiable, car une annonce vendue n'est plus modifiable (RG-10) et le montant total est de toute façon figé dans la commande.

---

## 3. Correspondance entités → tables

Les noms du MCD sont en français. Les tables et colonnes sont en anglais, pour suivre les conventions de Laravel (`email`, `password`, `created_at`… sont attendus par le framework). Chaque migration indique en commentaire l'attribut MCD de chaque colonne.

Toutes les tables ont `created_at` et `updated_at`. Quand le MCD a une date de création (date d'inscription, date d'ajout, date d'envoi…), c'est `created_at` qui la porte.

### Extension → `sets`

| MCD | Colonne | Type |
|---|---|---|
| id_extension | id | bigint, PK |
| nom | name | varchar (nom anglais, ex. « Base Set ») |
| nom_fr | name_fr | varchar, nullable (ex. « Set de Base ») — ajouté le 01/12/2026 |
| date_sortie | released_at | date, nullable |
| logo | logo | varchar, nullable |
| slug | slug | varchar, **unique** |

### Carte → `cards`

| MCD | Colonne | Type |
|---|---|---|
| id_carte | id | PK |
| *contenir* | set_id | FK → sets |
| nom | name | varchar, indexé (nom anglais, ex. « Charizard ») |
| nom_fr | name_fr | varchar, nullable, indexé (ex. « Dracaufeu ») — ajouté le 01/12/2026 |
| numero | number | varchar(10) (unique avec set_id) |
| rarete | rarity | varchar, indexé |
| image | image | varchar, nullable |
| id_externe | external_id | varchar, **unique** (id de l'API, ex. `base1-4`) |

### Utilisateur → `users`

| MCD | Colonne | Type |
|---|---|---|
| id_utilisateur | id | PK |
| pseudo | username | varchar(20), **unique** (RG-01) |
| prenom / nom | first_name / last_name | varchar, nullable |
| adresse_mail | email | varchar, **unique** |
| mot_de_passe | password | varchar (haché en bcrypt) |
| adresse, code_postal, ville | address, postal_code, city | varchar, nullable |
| pays | country | char(2), code ISO (FR, BE…) |
| date_inscription | created_at | timestamp |
| role | role | varchar → `UserRole` (user, moderator, admin) |
| date_verif_email | email_verified_at | timestamp, nullable |
| suspension | suspended_at | timestamp, nullable (nul = compte actif) |
| id_stripe | stripe_account_id | varchar, unique, nullable |
| compte_active | stripe_account_active | boolean (RG-02) |

L'identité et l'adresse sont nullables. À l'inscription, on ne demande que le pseudo, l'email et le mot de passe. L'adresse devient nécessaire au moment d'acheter.

### Annonce → `listings`

| MCD | Colonne | Type |
|---|---|---|
| id_annonce | id | PK |
| *Publier* | seller_id | FK → users |
| *Vendre* | card_id | FK → cards |
| *DONNER LIEU* | order_id | FK → orders, nullable |
| *Réserver* | checkout_id | FK → checkouts, nullable (paiement en cours qui réserve l'annonce, RG-19) — ajouté le 08/12/2026 |
| description | description | text, nullable |
| date | created_at | timestamp |
| prix | price | **entier, en centimes** |
| etat | card_condition | varchar → `CardCondition`, nul si gradée |
| edition | edition | varchar → `Edition` |
| langue | language | varchar → `Language` |
| gradee | is_graded | boolean |
| organisme_grading | grading_company | varchar → `GradingCompany`, nullable |
| note_si_gradee | grade | decimal(3,1), nullable |
| mode_envoi | shipping_method | varchar → `ShippingMethod` |
| statut | status | varchar → `ListingStatus` |

La colonne s'appelle `card_condition` et non `condition`, car `CONDITION` est un mot réservé de MySQL.

### Photo → `listing_photos`

| MCD | Colonne | Type |
|---|---|---|
| id_photo | id | PK |
| *Illustrer* | listing_id | FK → listings |
| chemin | path | varchar |
| position | position | tinyint, 1 à 8 (unique avec listing_id) |
| date_ajout | created_at | timestamp |

### Commande → `orders`

| MCD | Colonne | Type |
|---|---|---|
| id_commande | id | PK |
| *PASSER* | buyer_id | FK → users |
| prix | subtotal | entier (centimes) |
| frais_port | shipping_fee | entier (centimes) |
| frais_protection | protection_fee | entier (centimes) |
| total | total | entier (centimes) |
| statut | status | varchar → `OrderStatus` |
| numero_suivi | tracking_number | varchar, nullable |
| id_paiement_stripe | stripe_payment_intent_id | varchar, unique |
| date_paiement | paid_at | timestamp, **non nul** (la commande naît payée, RG-20) |
| date_expedition | shipped_at | timestamp, nullable |
| date_reception | received_at | timestamp, nullable |
| id_transfert_stripe | stripe_transfer_id | varchar, nullable, unique : versement au vendeur (RG-24) — ajouté le 10/12/2026 |
| id_remboursement_stripe | stripe_refund_id | varchar, nullable, unique : remboursement de l'acheteur (RG-21, RG-22, RG-26) — ajouté le 10/12/2026 |
| date_cloture | closed_at | timestamp, nullable : commande terminée ou remboursée — ajouté le 10/12/2026 |
| prenom, nom, adresse, ville, code_postal, pays | shipping_first_name, shipping_last_name, shipping_address, shipping_city, shipping_postal_code, shipping_country | adresse **recopiée** |

Cycle de vie (machine à états `OrderStatus::canTransitionTo()` + `Order::transitionTo()`, tâche n° 23) : `paid` → `shipped` (le vendeur saisit le suivi, RG-21) ou `refunded` (annulation par le vendeur, RG-22, ou tâche planifiée `orders:cancel-unshipped` à J+5, RG-21) ; `shipped` → `completed` (réception confirmée par l'acheteur ou par `orders:auto-confirm` à J+7, RG-23 : le vendeur est payé, RG-24) ou `disputed` (RG-25) ; `disputed` → `refunded` ou `completed` (décision du modérateur, RG-26).

### Historique de commande → `order_status_history` (ajoutée le 10/12/2026, tâche n° 23)

« Chaque transition est tracée (date, auteur) » : une ligne par changement de statut d'une commande, écrite par `Order::transitionTo()` (et une à la naissance de la commande).

| MCD | Colonne | Type |
|---|---|---|
| id_historique | id | PK |
| *Concerner* (Commande 0,n — Historique 1,1) | order_id | FK → orders, CASCADE |
| *Effectuer* (Utilisateur 0,n — Historique 0,1) | user_id | FK → users, nullable (nul = action automatique : tâche planifiée ou webhook), SET NULL |
| ancien_statut | from_status | varchar, nullable (nul à la naissance) |
| nouveau_statut | to_status | varchar → `OrderStatus` |
| motif | note | varchar(500), nullable (motif d'annulation, décision de litige) |
| date | created_at | timestamp |

### Paiement → `checkouts` (ajoutée le 08/12/2026, tâche n° 21)

Une **tentative de paiement** d'une commande, pour un seul vendeur. La commande ne naît qu'au webhook Stripe, une fois le paiement validé (RG-20). Entre le clic sur « Payer » et ce webhook, il faut pourtant garder les montants calculés au moment du clic (RG-16), l'adresse saisie dans le panier et la réservation des annonces avec son heure d'expiration (RG-19). Un paiement abandonné expire et libère ses annonces sans jamais créer de commande : la table `orders` ne contient que de vraies ventes.

| MCD | Colonne | Type |
|---|---|---|
| id_paiement | id | PK |
| *Régler* (Utilisateur 0,n — Paiement 1,1) | buyer_id | FK → users |
| *Aboutir* (Paiement 0,1 — Commande 0,1) | order_id | FK → orders, nullable, **unique** (rempli par le webhook, tâche n° 22) |
| statut | status | varchar → `CheckoutStatus` (pending, paid, expired) |
| id_session_stripe | stripe_checkout_session_id | varchar, unique, nullable (`cs_…`) |
| url_paiement | stripe_checkout_url | text, nullable (page de paiement hébergée par Stripe) |
| prix, mode_envoi, frais_port, frais_protection, total | subtotal, shipping_method, shipping_fee, protection_fee, total | entiers (centimes), **figés au clic** |
| prenom, nom, adresse, code_postal, ville, pays | shipping_* | adresse de livraison saisie dans le panier |
| date_expiration | expires_at | timestamp, indexé (fin de la réservation de 30 min) |
| date_creation | created_at | timestamp |

Association *Réserver* (Paiement 1,n — Annonce 0,1) : portée par `listings.checkout_id`, comme *DONNER LIEU* pour la commande.

Cycle de vie : `pending` (annonces réservées, acheteur sur la page Stripe) → `paid` (webhook, la commande est créée) ou `expired` (annulé par l'acheteur, Stripe indisponible, ou délai dépassé : la tâche planifiée `checkouts:release-expired` libère les annonces chaque minute).

### Avis → `reviews`

| MCD | Colonne | Type |
|---|---|---|
| id_avis | id | PK |
| *NOTER* | order_id | FK → orders, **unique** |
| Note | rating | tinyint, 1 à 5 |
| commentaire | comment | varchar(500), nullable |
| reponse_vendeur | seller_reply | varchar(500), nullable |
| date_reponse_vendeur | seller_replied_at | timestamp, nullable |
| date_avis | created_at | timestamp |

### Commentaire → `comments`

| MCD | Colonne | Type |
|---|---|---|
| id_commentaire | id | PK |
| *Recevoir* | listing_id | FK → listings |
| *Ecrire* | user_id | FK → users |
| *Répondre* | parent_id | FK → comments, nullable |
| contenu | content | varchar(500) |
| masque | is_hidden | boolean |
| motif_masquage | hidden_reason | varchar, nullable |
| date | created_at | timestamp |

### Conversation → `conversations`

| MCD | Colonne | Type |
|---|---|---|
| id_conversation | id | PK |
| *OUVRIR* | listing_id | FK → listings |
| *Initier* | buyer_id | FK → users |
| date_debut | created_at | timestamp |

Le vendeur n'est pas stocké : c'est celui de l'annonce (`listing.seller`). Le stocker en plus créerait une redondance qui pourrait se contredire.

### Message → `messages`

| MCD | Colonne | Type |
|---|---|---|
| id_message | id | PK |
| *AVOIR* | conversation_id | FK → conversations |
| *Envoyer* | sender_id | FK → users |
| contenu | content | varchar(2000) |
| date_envoi | created_at | timestamp |
| date_lecture | read_at | timestamp, nullable (nul = non lu) |

### Litige → `disputes`

| MCD | Colonne | Type |
|---|---|---|
| id_litige | id | PK |
| *DONNER* | order_id | FK → orders, **unique** |
| *Trancher* | moderator_id | FK → users, nullable |
| motif | reason | varchar → `DisputeReason` |
| description | description | text |
| statut | status | varchar → `DisputeStatus` |
| decision | decision | varchar → `DisputeDecision`, nullable |
| justification | justification | text, nullable |
| date_ouverture | created_at | timestamp |
| date_resolution | resolved_at | timestamp, nullable |

### Signalement → `reports`

| MCD | Colonne | Type |
|---|---|---|
| id_signalement | id | PK |
| *Rediger* | reporter_id | FK → users |
| *Viser* | listing_id | FK → listings, nullable |
| *Concerner* | comment_id | FK → comments, nullable |
| motif | reason | varchar |
| description | description | text, nullable |
| statut | status | varchar → `ReportStatus` |
| date_debut | created_at | timestamp |

---

### Journal de modération → `moderation_logs` (ajoutée le 10/12/2026, tâche n° 31)

« Journal des actions de modération » (Trello) : qui a fait quoi, sur quoi, quand et pourquoi. Écrite par les actions de `app/Actions/Moderation` (et par la décision d'un litige, tâche n° 33).

| MCD | Colonne | Type |
|---|---|---|
| id_journal | id | PK |
| *Moderer* (Utilisateur 0,n — Journal 0,1) | moderator_id | FK → users, nullable (nul = action automatique), RESTRICT |
| action | action | varchar → `ModerationAction` (annonce masquée, commentaire réaffiché, signalement classé, compte suspendu, rôle modifié, litige tranché…) |
| élément visé | subject_type, subject_id | polymorphe : annonce, commentaire, signalement, utilisateur, litige |
| motif | reason | varchar(500), nullable : motif communiqué à l'auteur (RG-12) |
| date | created_at | timestamp |

Choix : une table polymorphe plutôt qu'une table de journal par type d'élément. Une seule page « Journal » lit tout l'historique, dans l'ordre. Le motif de masquage d'une annonce y est lu (pas de colonne `motif_masquage` dans `listings`, contrairement aux commentaires du MCD).

### Litiges et SAV (ajoutées le 10/12/2026, tâche n° 33)

| Table | Entité MCD à ajouter | Colonnes | Association |
|---|---|---|---|
| `dispute_photos` | Photo de litige | id, dispute_id (FK, CASCADE), path, created_at | *Prouver* (Litige 0,n — Photo de litige 1,1). Fichiers sur le disque **privé**, servis seulement aux participants et à l'équipe (US-08) |
| `dispute_messages` | Message de litige | id, dispute_id (FK, CASCADE), user_id (FK, RESTRICT), content (≤ 2 000), created_at | *Échanger* (Litige 0,n — Message 1,1), *Écrire* (Utilisateur 0,n — Message 1,1) : fil acheteur / vendeur / équipe |
| `support_requests` | Réclamation | id, user_id (FK nullable, SET NULL : un visiteur peut écrire), order_id (FK nullable, SET NULL), name, email, subject, message, status (open, closed), timestamps | *Concerner* (Commande 0,n — Réclamation 0,1), RG-27 |

### Notifications du site → `notifications` (ajoutée le 13/12/2026, tâche n° 34)

Table **technique** de Laravel (comme `jobs` ou `sessions`), absente du MCD : elle garde la version courte des emails envoyés à un utilisateur (`data` : titre, texte, lien) et la date de lecture (`read_at`). Elle ne porte aucune règle métier et est vidée à la suppression du compte.

### Jetons d'API → `personal_access_tokens` (ajoutée le 10/12/2026, tâche n° 36)

Table technique de **Laravel Sanctum**, créée par la migration fournie avec le paquet. Elle sert l'API REST v1 (docs/api.md).

Colonnes :
- `tokenable_type` + `tokenable_id` : propriétaire du jeton (polymorphe, ici toujours un `User`) ;
- `name` : nom de l'appareil ;
- `token` : **empreinte SHA-256** du jeton, unique ; le jeton en clair n'est jamais stocké ;
- `abilities`, `last_used_at`, `expires_at`, `timestamps`.

Association à ajouter au MCD : *Posséder* (Utilisateur 0,n — Jeton 1,1).

## 4. Contraintes posées en base

La validation côté serveur reste la première ligne de défense. Les contraintes en base sont le **dernier filet de sécurité** : même un bug ou une requête directe ne peut pas enregistrer une donnée incohérente.

### Unicité

| Contrainte | Règle |
|---|---|
| `users.username`, `users.email` | RG-01 |
| `cards (set_id, number)`, `cards.external_id` | une carte n'existe qu'une fois dans le catalogue |
| `listing_photos (listing_id, position)` | pas deux photos à la même place |
| `reviews.order_id` | un avis par commande (RG-28) |
| `checkouts.order_id`, `checkouts.stripe_checkout_session_id` | un paiement aboutit à une commande au plus ; une page Stripe par paiement |
| `disputes.order_id` | un litige au plus par commande |
| `conversations (listing_id, buyer_id)` | une conversation par couple annonce / acheteur (RG-31) |
| `reports (reporter_id, listing_id)` et `(reporter_id, comment_id)` | un signalement par utilisateur et par élément (RG-13). Un index unique accepte plusieurs NULL, donc les deux contraintes cohabitent |

### CHECK (MySQL 8)

| Nom | Règle |
|---|---|
| `chk_reports_target` | contrainte XT du MCD : annonce **ou** commentaire, jamais les deux, jamais aucun |
| `chk_listings_price` | prix entre 100 et 1 000 000 centimes (RG-09) |
| `chk_listings_grading` | gradée ⇒ organisme + note, sans état ; non gradée ⇒ état, sans organisme ni note (RG-07) |
| `chk_listings_grade` | note de 1 à 10, par demi-points (RG-07) |
| `chk_listing_photos_position` | position de 1 à 8 |
| `chk_orders_total` | total = prix + port + frais de protection (RG-16) |
| `chk_checkouts_total` | même règle pour le paiement (RG-16) |
| `chk_reviews_rating` | note de 1 à 5 (RG-28) |
| `chk_disputes_resolution` | litige tranché ⇒ décision + modérateur + date (RG-26, décision tracée) |

Ces CHECK ne sont créées que sous MySQL. Les tests en local tournent sur SQLite en mémoire, qui ne sait pas ajouter une contrainte à une table existante. La CI, elle, lance les tests sur MySQL : les CHECK y sont vérifiées par [SchemaTest.php](../tests/Feature/Database/SchemaTest.php).

### Ce qui ne peut pas s'écrire en SQL (vérifié par le code)

- 2 à 8 photos par annonce (RG-08) : une contrainte ne peut pas compter des lignes d'une autre table.
- Une commande ne contient que des annonces d'un même vendeur (RG-18).
- On ne note qu'une commande terminée, dans les 14 jours (RG-28).
- Les transitions de statut autorisées (machine à états). Pour les commandes, même principe : `OrderStatus::canTransitionTo()` et `Order::transitionTo()`, qui écrit aussi l'historique. Pour les annonces : `ListingStatus::canTransitionTo()` liste les transitions, et `Listing::transitionTo()` refuse les autres. Il fait une mise à jour conditionnelle (`UPDATE … WHERE status = <statut lu>`) pour qu'un changement concurrent, par exemple une réservation entre-temps, ne soit jamais écrasé.

### Suppressions (ON DELETE)

- **CASCADE** pour ce qui n'a pas de sens sans son parent : photos d'une annonce, messages d'une conversation, réponses à un commentaire, avis et litige d'une commande.
- **RESTRICT** pour tout ce qui touche aux utilisateurs, au catalogue et aux commandes. Un utilisateur n'est jamais supprimé, il est **anonymisé** (RG-03), pour garder l'historique des commandes. Une carte du catalogue ne peut pas disparaître si des annonces la référencent.
- **RESTRICT** aussi pour les signalements : un élément signalé ne disparaît pas avant que le modérateur l'ait traité. MySQL interdit de toute façon une action CASCADE sur une colonne utilisée dans une contrainte CHECK.

---

## 5. Choix techniques à savoir justifier

- **Montants en centimes (entiers).** Un `float` ne représente pas exactement 0,10 € : 0,1 + 0,2 donne 0,30000000000000004. Avec des entiers, les calculs de frais sont exacts.
- **Montants figés dans la commande.** Les frais sont paramétrables et peuvent changer. Une commande garde le montant réellement payé : on le copie, on ne le recalcule jamais.
- **Adresse de livraison recopiée dans la commande.** Si l'acheteur déménage, ses anciennes commandes gardent l'adresse où elles ont été envoyées.
- **Statuts en `varchar` + Enums PHP, pas en `ENUM` MySQL.** Ajouter une valeur à un `ENUM` MySQL oblige à modifier la table. Avec une chaîne, la liste des valeurs vit dans le code (`app/Enums`), et Eloquent convertit automatiquement la valeur en objet PHP typé.
- **`suspended_at` plutôt qu'un booléen `suspension`.** Il contient la même information (nul = actif), avec en plus la date de la suspension.
- **`$fillable` limité dans les modèles.** Seuls les champs qu'un utilisateur a le droit de saisir sont remplissables en masse. `role`, `suspended_at`, `seller_id`, `status`, les montants… ne le sont pas. Ça bloque l'attaque par *mass assignment*, où quelqu'un ajouterait `role=admin` dans un formulaire.
- **Table technique `stripe_events` (hors MCD, 08/12/2026).** Elle garde l'id (`evt_…`, clé primaire), le type et la date de traitement de chaque événement de webhook reçu. Stripe renvoie un événement tant qu'il n'a pas reçu de réponse : grâce à la clé primaire, un doublon est ignoré par la base elle-même, et un paiement ne crée jamais deux commandes (RG-20). Elle ne figure pas dans le MCD car elle ne décrit pas le métier mais le dialogue avec le prestataire de paiement. Détails : [paiement-stripe.md](paiement-stripe.md).
- **Appels à Stripe sous verrou, dans la transaction (tâche n° 23).** Verser au vendeur ou rembourser l'acheteur se fait pendant que la commande est verrouillée (`lockForUpdate`) : si Stripe échoue, la transaction est annulée et la commande garde son statut, l'action pourra être relancée. Chaque appel porte une clé d'idempotence (`payout-order-{id}`, `refund-order-{id}`) : même rejoué, Stripe ne verse ou ne rembourse qu'une fois.
- **Index.** MySQL indexe déjà les clés étrangères. On ajoute des index sur les colonnes filtrées par la recherche (US-02) : statut + prix, statut + date, état, édition, langue, gradée, rareté et nom de carte.

---

## 6. Ce qui viendra avec les prochaines tâches

Le schéma actuel est **exactement** le MCD. Certaines règles demanderont des colonnes ou des tables en plus. Il faudra les ajouter **dans le MCD Looping aussi**, pour que le schéma défendu en soutenance reste identique à la base.

| Besoin | Règle | Tâche Notion |
|---|---|---|
| Avatar et bio de l'utilisateur | US-27 | n° 14 profil |
| Notifications in-app | RG-12 | n° 34 notifications |

### Points d'attention

- La suppression de compte du starter kit (Paramètres) supprime réellement l'utilisateur. Avec les clés en RESTRICT, elle échouera dès que l'utilisateur aura une annonce ou une commande. Il faudra la remplacer par l'anonymisation de RG-03 (tâche n° 14).
- Un commentaire signalé ne peut pas être supprimé par son auteur tant que le signalement existe. Il faudra décider du comportement (masquer plutôt que supprimer, par exemple) lors de la tâche commentaires.
