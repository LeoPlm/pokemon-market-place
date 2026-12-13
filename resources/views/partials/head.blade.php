<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ isset($title) ? $title . ' · ' . config('app.name') : config('app.name') }}</title>

{{-- Référencement et partage (tâche n° 48). L'espace connecté n'est pas indexé. --}}
@if ($noindex ?? false)
  <meta name="robots" content="noindex">
@else
  @php($metaDescription = $description ?? 'Achetez et vendez des cartes Pokémon de 1ʳᵉ génération entre particuliers, avec un paiement bloqué jusqu\'à la réception.')
  <meta name="description" content="{{ $metaDescription }}">
  <link rel="canonical" href="{{ url()->current() }}">
  <meta property="og:type" content="website">
  <meta property="og:locale" content="fr_FR">
  <meta property="og:site_name" content="{{ config('app.name') }}">
  <meta property="og:title" content="{{ $title ?? config('app.name') }}">
  <meta property="og:description" content="{{ $metaDescription }}">
  <meta property="og:url" content="{{ url()->current() }}">
  @if ($image ?? null)
    <meta property="og:image" content="{{ $image }}">
  @endif
  <meta name="twitter:card" content="summary">
@endif

{{-- Polices de la piste C, servies par Bunny Fonts (hébergé en Europe, sans traçage, contrairement à Google Fonts) --}}
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600|space-grotesk:500,700" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- Mode clair/sombre choisi dans Paramètres > Apparence. Les pages publiques n'existent qu'en clair (maquettes). --}}
@unless ($lightOnly ?? false)
  @fluxAppearance
@endunless
