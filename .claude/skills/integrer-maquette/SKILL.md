---
name: integrer-maquette
description: Intégrer un écran ou un composant des maquettes Figma (piste C) de la marketplace Pokémon en Blade + Tailwind 4 + Livewire/Volt, fidèle à la maquette et responsive. À utiliser quand on demande de créer ou refaire une page, de « coller à la maquette » ou d'intégrer un écran Figma.
---

# Intégrer une maquette Figma

L'intégration est notée par le jury (« qualité d'intégration de la maquette ») : viser la fidélité au pixel près, sur mobile et desktop.

## 1. Trouver l'écran
- Fichier Figma `598F85KWGrhygfKUotjdpl`. Node ids des maquettes (desktop / mobile) et des wireframes : tableau de AGENT.md §7.
- Pas de maquette haute fidélité pour cet écran ? Partir du **wireframe** et appliquer le style de la piste C (mêmes composants, couleurs, typos que les écrans existants).

## 2. Lire la maquette (connecteur Figma)
1. `create_session` avec la clé du fichier et une courte description ; réutiliser le `sessionId`.
2. Charger le skill `figma-design-to-code` (obligatoire avant `get_design_context`).
3. `get_design_context` puis `get_screenshot` sur le node de la maquette desktop, puis de la maquette mobile si elle existe. Ne pas appeler `get_metadata` sur une page entière (réponse trop grosse).
4. Le code renvoyé (souvent React) n'est qu'une **référence** : le traduire, ne jamais ajouter de React.

## 3. Traduire dans le projet
- Page : composant **Volt** dans `resources/views/livewire/<domaine>/<page>.blade.php`, route `Volt::route(...)` dans `routes/web.php` avec une URL lisible en français (`/extensions/base-set`, `/annonces/12-dracaufeu-…`).
- Layout : `#[Layout('components.layouts.public')]` pour les pages publiques, `components.layouts.app` pour l'espace connecté.
- **Réutiliser** avant de créer : `x-listing-card`, `x-badge`, `x-brand-logo`, composants Flux (`flux:button`, `flux:input`, `flux:switch`, modales, pagination), helpers d'affichage (`Money::format`, `Listing::formattedPrice()`, `Card::title()`, `label()` des enums). Un élément répété sur plusieurs écrans devient un composant Blade dans `resources/views/components`.
- Couleurs et polices : uniquement les tokens de `resources/css/app.css` (`brand`, `brand-hover`, `brand-soft`, `brand-muted`, `highlight`, neutres `zinc` = slate, `font-display`, `max-w-page`). Aucune couleur en hexadécimal en dur, rien hors palette.
- Filtres et options de page reflétés dans l'URL (`#[Url(as: '…')]`).
- Données : charger les relations à l'avance (`with`, `withCount`), pas de requête par élément de liste.
- Contenu utilisateur toujours en `{{ }}`.

## 4. Responsive, états, accessibilité
- Mobile d'abord (≥ 360 px), puis `sm:`, `md:`, `lg:` jusqu'à 1440 px.
- Prévoir les états **vide**, **chargement** (`wire:loading`), **erreur** et **succès**.
- HTML sémantique (`header`, `nav`, `main`, `article`, titres dans l'ordre), `alt` sur les images, labels sur les champs, focus visible, contrastes suffisants, fil d'Ariane avec `aria-current`.

## 5. Vérifier
- Comparer visuellement la page (http://localhost:8001) avec `get_screenshot`, en desktop et en mobile ; corriger les écarts d'espacement, de taille de police et d'alignement.
- Test Pest de la page (affichage, accès autorisé / refusé, états vides).
- `docker compose exec app npm run format`, puis Pint, Larastan et les tests (voir skill `nouvelle-fonctionnalite`).
