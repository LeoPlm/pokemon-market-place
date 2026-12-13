{{--
  Layout des pages publiques (visiteurs et connectés) : header, contenu, footer (maquettes Figma, piste C).
  Utilisation : <x-layouts.public title="Recherche"> … </x-layouts.public>
  ou, pour un composant Livewire plein écran : #[Layout('components.layouts.public')].
--}}
@props(['title' => null, 'description' => null, 'image' => null])

@php
  $user = auth()->user();
  // Mêmes conditions que la barre latérale de l'espace connecté. « Vendre une carte » : un vendeur activé va au
  // formulaire ; un acheteur sans compte vendeur va d'abord l'activer (RG-02) ; un visiteur sera invité à se connecter.
  $canSell = $user === null || $user->canTrade();
  $sellUrl =
      $user === null || $user->can('create', App\Models\Listing::class)
          ? route('listings.create')
          : route('settings.seller');
  $hasListings = $user !== null && ($user->can('create', App\Models\Listing::class) || $user->listings()->exists());
  // Panier (tâche n° 21) : nombre de cartes, lu en session sans requête
  $cartCount = $user !== null ? app(App\Services\Cart::class)->count() : 0;

  // Liens du footer
  $footerLinks = [
      'Comment ça marche' => 'how-it-works',
      'FAQ' => 'faq',
      'Contact SAV' => 'contact',
      'CGU' => 'legal.terms',
      'CGV' => 'legal.sales',
      'Mentions légales' => 'legal.notice',
      'Confidentialité' => 'legal.privacy',
  ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head', [
      'title' => $title,
      'description' => $description,
      'image' => $image,
      'lightOnly' => true,
  ])
</head>

<body class="flex min-h-screen flex-col bg-white font-sans text-zinc-900 antialiased">
  {{-- Accessibilité : au clavier, la première touche Tab propose de sauter directement au contenu --}}
  <a href="#contenu"
    class="sr-only focus:not-sr-only focus:absolute focus:left-4 focus:top-4 focus:z-50 focus:rounded focus:bg-white focus:px-4 focus:py-2 focus:shadow">
    Aller au contenu
  </a>

  <header class="border-b border-zinc-200 bg-white">
    <div class="max-w-page mx-auto flex h-[72px] w-full items-center gap-6 px-4 sm:px-6">
      <a href="{{ route('home') }}" class="shrink-0" wire:navigate>
        <x-brand-logo />
      </a>

      {{-- Barre de recherche : dans le header sur desktop, sur une seconde ligne en mobile (plus bas) --}}
      <div class="hidden flex-1 md:block">
        @include('partials.search-bar', ['id' => 'header-search'])
      </div>
      <div class="flex-1 md:hidden"></div>

      {{-- Desktop --}}
      <nav aria-label="Navigation principale" class="hidden items-center gap-6 text-sm font-semibold md:flex">
        <a href="{{ route('catalog.sets') }}" class="hover:text-brand" wire:navigate>Extensions</a>

        @if ($canSell)
          <a href="{{ $sellUrl }}" class="hover:text-brand" wire:navigate>Vendre une carte</a>
        @endif

        @auth
          @if ($hasListings)
            <a href="{{ route('listings.mine') }}" class="hover:text-brand" wire:navigate>Mes annonces</a>
          @endif

          <livewire:messages.unread-badge />
          <a href="{{ route('cart') }}" class="hover:text-brand" wire:navigate>Panier ({{ $cartCount }})</a>
          <livewire:notifications.badge />

          <flux:dropdown position="bottom" align="end">
            <button type="button"
              class="bg-brand-muted text-brand hover:ring-brand/30 flex size-9 items-center justify-center rounded-full text-sm font-semibold hover:ring-2"
              aria-label="Menu du compte de {{ $user->username }}">
              {{ $user->initials() }}
            </button>

            <flux:menu class="min-w-56">
              <div class="px-2 py-1.5 text-sm">
                <p class="font-semibold">{{ $user->username }}</p>
                <p class="truncate text-xs text-zinc-500">{{ $user->email }}</p>
              </div>
              <flux:menu.separator />
              <flux:menu.item :href="route('dashboard')" icon="home" wire:navigate>Tableau de bord</flux:menu.item>
              <flux:menu.item :href="route('orders.purchases')" icon="shopping-bag" wire:navigate>Mes achats
              </flux:menu.item>
              @if ($hasListings)
                <flux:menu.item :href="route('orders.sales')" icon="banknotes" wire:navigate>Mes ventes</flux:menu.item>
              @endif
              @can('access-backoffice')
                <flux:menu.item :href="route('backoffice.dashboard')" icon="shield-check" wire:navigate>Back-office
                </flux:menu.item>
              @endcan
              <flux:menu.item :href="route('settings.profile')" icon="cog" wire:navigate>Paramètres</flux:menu.item>
              <flux:menu.separator />
              <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                  Se déconnecter
                </flux:menu.item>
              </form>
            </flux:menu>
          </flux:dropdown>
        @else
          <a href="{{ route('login') }}" class="hover:text-brand" wire:navigate>Connexion</a>
          <flux:button :href="route('register')" variant="primary" size="sm" wire:navigate>Inscription</flux:button>
        @endauth
      </nav>

      {{-- Mobile : tout passe dans un menu déroulant --}}
      <flux:dropdown position="bottom" align="end" class="md:hidden">
        <flux:button variant="ghost" icon-trailing="bars-3">Menu</flux:button>

        <flux:menu class="min-w-56">
          <flux:menu.item :href="route('catalog.sets')" icon="squares-2x2" wire:navigate>Extensions</flux:menu.item>

          @if ($canSell)
            <flux:menu.item :href="$sellUrl" icon="plus" wire:navigate>Vendre une carte
            </flux:menu.item>
          @endif

          @auth
            @if ($hasListings)
              <flux:menu.item :href="route('listings.mine')" icon="rectangle-stack" wire:navigate>Mes annonces
              </flux:menu.item>
            @endif
            <flux:menu.item :href="route('messages.index')" icon="chat-bubble-left-right" wire:navigate>Messages
            </flux:menu.item>
            <flux:menu.item :href="route('notifications.index')" icon="bell" wire:navigate>Notifications
            </flux:menu.item>
            <flux:menu.item :href="route('cart')" icon="shopping-cart" wire:navigate>Panier ({{ $cartCount }})
            </flux:menu.item>
            <flux:menu.item :href="route('dashboard')" icon="home" wire:navigate>Tableau de bord</flux:menu.item>
            <flux:menu.item :href="route('orders.purchases')" icon="shopping-bag" wire:navigate>Mes achats
            </flux:menu.item>
            @if ($hasListings)
              <flux:menu.item :href="route('orders.sales')" icon="banknotes" wire:navigate>Mes ventes</flux:menu.item>
            @endif
            <flux:menu.item :href="route('settings.profile')" icon="cog" wire:navigate>Paramètres</flux:menu.item>
            <flux:menu.separator />
            <form method="POST" action="{{ route('logout') }}">
              @csrf
              <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
                Se déconnecter
              </flux:menu.item>
            </form>
          @else
            <flux:menu.item :href="route('login')" icon="arrow-right-end-on-rectangle" wire:navigate>Connexion
            </flux:menu.item>
            <flux:menu.item :href="route('register')" icon="user-plus" wire:navigate>Inscription</flux:menu.item>
          @endauth
        </flux:menu>
      </flux:dropdown>
    </div>

    <div class="border-t border-zinc-200 px-4 py-2 md:hidden">
      @include('partials.search-bar', ['id' => 'mobile-search'])
    </div>
  </header>

  <main id="contenu" class="flex-1">
    {{ $slot }}
  </main>

  <footer class="bg-zinc-900 text-[13px] text-zinc-300">
    <div
      class="max-w-page mx-auto flex w-full flex-col-reverse gap-4 px-4 py-8 sm:px-6 md:flex-row md:items-center md:justify-between">
      <p>© {{ now()->year }} — {{ config('app.name') }}</p>

      <nav aria-label="Liens utiles">
        <ul class="flex flex-wrap gap-x-6 gap-y-2">
          @foreach ($footerLinks as $label => $routeName)
            <li>
              @if (Route::has($routeName))
                <a href="{{ route($routeName) }}" class="hover:text-white">{{ $label }}</a>
              @else
                <span>{{ $label }}</span>
              @endif
            </li>
          @endforeach
        </ul>
      </nav>
    </div>
  </footer>

  @fluxScripts
</body>

</html>
