<meta charset="utf-8" />
<meta name="viewport" content="width=device-width, initial-scale=1.0" />

<title>{{ isset($title) ? $title . ' · ' . config('app.name') : config('app.name') }}</title>

{{-- Polices de la piste C, servies par Bunny Fonts (hébergé en Europe, sans traçage, contrairement à Google Fonts) --}}
<link rel="preconnect" href="https://fonts.bunny.net">
<link href="https://fonts.bunny.net/css?family=inter:400,500,600|space-grotesk:500,700" rel="stylesheet" />

@vite(['resources/css/app.css', 'resources/js/app.js'])

{{-- Mode clair/sombre choisi dans Paramètres > Apparence. Les pages publiques n'existent qu'en clair (maquettes). --}}
@unless ($lightOnly ?? false)
  @fluxAppearance
@endunless
