---
name: relire-pr
description: Relire une pull request de la marketplace Pokémon (souvent celle de l'autre membre de l'équipe) avant le merge dans dev — conformité aux règles de gestion, sécurité, autorisations, tests, Gitflow et maquettes. À utiliser quand on demande de vérifier, relire ou valider une PR ou une branche.
---

# Relire une PR

Objectif : dire clairement si la PR peut être mergée, avec les points **bloquants** séparés des **remarques**. Ne jamais merger, approuver ni commenter sur GitHub sans demande explicite.

## 1. Récupérer la PR
- Numéro ou branche donnés par l'utilisateur. Infos et checks : `gh pr view <n>` / `gh pr checks <n>` si `gh` est authentifié, sinon l'API publique (`https://api.github.com/repos/LeoPlm/pokemon-market-place/pulls/<n>`).
- Récupérer le code sans toucher au travail en cours : `git fetch origin` puis `git diff origin/dev...origin/<branche>` (ou un `git worktree` pour lancer les tests).
- Vérifier que la branche est à jour avec `dev` (sinon conflits possibles au merge).

## 2. Gitflow et CI
- Branche `feature|fix|chore|docs|refactor|test|ci/<nom>` vers `dev` ; titre de PR en Conventional Commits.
- Les 5 checks sont verts : Pint, Prettier, Larastan, Pest, Gitflow. Si un check échoue, trouver la **cause** (et distinguer un vrai bug d'un test instable).
- Pas de fichiers parasites : `.env`, secrets, `public/hot`, `public/build`, fichiers de l'IDE, dumps.

## 3. Points à vérifier dans le code
**Bloquants :**
- Une RG (AGENT.md §5) contredite ou une valeur *paramétrable* codée en dur.
- Sécurité (§8) : `{!! !!}` sur du contenu utilisateur, saisie dans `DB::raw`/`whereRaw`/`orderByRaw`, colonne de tri hors liste blanche, formulaire sans CSRF, upload non contrôlé (MIME, poids, nom), secret dans le code.
- Autorisation manquante : action sans Policy, propriété Livewire modifiable depuis le navigateur sans `#[Locked]` ou sans re-vérification côté serveur.
- Transition de statut hors machine à états ; montant calculé ailleurs que dans `OrderPricing` ou en float.
- Migration non reportée dans `docs/base-de-donnees.md` (et le MCD).
- Fonctionnalité hors périmètre (§10) ou technologie interdite (React/Vue, WebSocket, GraphQL).
- Fonctionnalité sans test, ou tests qui ne couvrent pas les refus d'autorisation.

**Remarques (non bloquantes) :** N+1 et requêtes répétées dans les vues, logique métier dans un composant Volt, duplication d'un composant du design system, écart avec la maquette Figma, accessibilité (`alt`, labels, clavier), textes non français, nommage.

## 4. Tester
Lancer la suite (dans le conteneur, sur la branche de la PR) : `php artisan test`, et ouvrir les pages modifiées sur http://localhost:8001 si la PR touche un écran.

## 5. Rendre l'avis
Format :
1. **Verdict** : « OK pour merger », « OK après corrections mineures » ou « À corriger avant merge ».
2. **Bloquants** : fichier:ligne, problème, correction proposée.
3. **Remarques** : idem, plus courtes.
4. Ce qui est bien fait (en une ou deux lignes).

Rappeler la méthode de merge : **Squash and merge** vers `dev`.
