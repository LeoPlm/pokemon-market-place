---
name: nouvelle-fonctionnalite
description: Démarrer et mener une tâche du projet (carte Trello / ligne Notion, user story US-xx) de bout en bout dans la marketplace Pokémon — branche Gitflow, règles de gestion, code Laravel/Livewire, tests Pest et vérifications. À utiliser quand on demande de coder une fonctionnalité, une user story ou une tâche numérotée du planning.
---

# Nouvelle fonctionnalité

Suivre les étapes dans l'ordre. `AGENT.md` est la référence : le relire si un point n'est pas clair.

## 1. Cadrer avant de coder
- Retrouver la tâche : numéro du planning (AGENT.md §12), user story (§10), carte Trello ou Notion si le lien est donné.
- Lister les **règles de gestion** concernées (RG-xx, §5), les permissions (§4), le cycle de vie touché (§5 « Cycles de vie ») et les tables (§6, `docs/base-de-donnees.md`).
- Vérifier que la fonctionnalité est **dans le périmètre** (§10). Si une décision est ouverte (§3) ou si une RG est ambiguë : **demander**, ne pas trancher.
- Si un écran est concerné, utiliser aussi le skill `integrer-maquette`.

## 2. Branche
```bash
git switch dev && git pull
git switch -c feature/<nom-court>   # ou fix/…, refactor/…, test/…
```
Ne jamais travailler sur `dev` ni `main`. Vérifier que le conteneur tourne : `docker compose ps`.

## 3. Coder
- Règles métier dans `app/Actions/<Domaine>` (une action = un cas d'usage) ou `app/Services`, **jamais** dans le composant Volt ni le contrôleur.
- Autorisations par les **Policies** (`app/Policies`), appelées dans le composant (`$this->authorize(...)`) ou par middleware `can:`.
- Statuts et listes de valeurs : **Enums** (`app/Enums`) ; transitions par la machine à états (`canTransitionTo()` / `transitionTo()`), toute transition absente du schéma est refusée.
- Montants en **centimes**, calculés uniquement par `App\Services\OrderPricing` ; délais et seuils *paramétrables* dans `config/marketplace.php` (+ `.env.example`), jamais en dur.
- Validation côté serveur (règles Livewire ou Form Request), messages en français.
- Paiement : jamais de montant venant du client, webhooks idempotents, `lockForUpdate` dans une transaction sur les annonces achetées. Stripe uniquement via `App\Services\StripeConnect`.
- Requêtes : Eloquent avec bindings, pas de saisie dans `DB::raw` / `whereRaw` ; éviter le N+1 (`with`, `withCount`, `withMin`).
- Vues : réutiliser le design system (AGENT.md §7 : layouts, `x-listing-card`, `x-badge`, composants Flux), `{{ }}` uniquement.
- Nouvelle migration : mettre à jour `docs/base-de-donnees.md` et signaler qu'il faut reporter le changement dans le MCD Looping.

## 4. Tester (Pest, `tests/Feature/<Domaine>`)
Couvrir au minimum :
- le cas nominal ;
- chaque refus d'autorisation (visiteur, autre utilisateur, email non vérifié, suspendu, vendeur non activé selon le cas) ;
- chaque transition de statut autorisée **et** interdite ;
- les calculs d'argent et les limites des RG (bornes min/max, délais) ;
- pour Stripe : le service est mocké, aucun appel réseau.

Noms de tests en français, décrivant la règle (`test('un vendeur ne peut pas acheter sa propre annonce', …)`). Pas de valeur aléatoire de factory qui puisse entrer en collision avec une valeur fixée dans le test.

## 5. Vérifier (dans le conteneur)
```bash
docker compose exec app vendor/bin/pint
docker compose exec app npm run format
docker compose exec app vendor/bin/phpstan analyse --memory-limit=1G
docker compose exec app php artisan test
```
Tout doit passer. Ouvrir la page concernée sur http://localhost:8001 pour vérifier le rendu (mobile et desktop) si un écran a changé.

## 6. Terminer
- Résumer à l'utilisateur : ce qui est fait, les RG couvertes, les tests ajoutés, ce qui reste ou a été laissé de côté.
- Proposer le message de commit et le titre de PR en Conventional Commits (`feat: …`), **sans committer, pousser ni ouvrir de PR** sauf demande explicite.
