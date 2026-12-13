<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head', ['noindex' => true])
</head>

<body class="min-h-screen bg-white dark:bg-zinc-800">
  <flux:sidebar sticky stashable class="border-r border-zinc-200 bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900">
    <flux:sidebar.toggle class="lg:hidden" icon="x-mark" />

    <a href="{{ route('dashboard') }}" class="mr-5 flex items-center space-x-2" wire:navigate>
      <x-app-logo class="size-8" href="#"></x-app-logo>
    </a>

    <flux:navlist variant="outline">
      <flux:navlist.group heading="Plateforme" class="grid">
        <flux:navlist.item icon="home" :href="route('dashboard')" :current="request()->routeIs('dashboard')"
          wire:navigate>Tableau de bord</flux:navlist.item>
        {{-- Vendeur activé : le formulaire. Acheteur : l'activation de son compte vendeur (RG-02) --}}
        @if (auth()->user()->canTrade())
          @php($sellRoute = auth()->user()->can('create', App\Models\Listing::class) ? 'listings.create' : 'settings.seller')
          <flux:navlist.item icon="plus" :href="route($sellRoute)" :current="request()->routeIs($sellRoute)"
            wire:navigate>Vendre une carte</flux:navlist.item>
        @endif
        {{-- Aussi pour un vendeur qui ne peut plus publier (suspendu…) : il doit pouvoir retirer ses annonces --}}
        @if (auth()->user()->can('create', App\Models\Listing::class) || auth()->user()->listings()->exists())
          <flux:navlist.item icon="rectangle-stack" :href="route('listings.mine')"
            :current="request()->routeIs('listings.mine', 'listings.edit')" wire:navigate>Mes annonces
          </flux:navlist.item>
        @endif
        {{-- Commandes (tâche n° 23) : un compte suspendu garde l'accès à ses commandes en cours --}}
        <flux:navlist.item icon="shopping-bag" :href="route('orders.purchases')"
          :current="request()->routeIs('orders.purchases')" wire:navigate>Mes achats</flux:navlist.item>
        @if (auth()->user()->stripe_account_id !== null || auth()->user()->listings()->exists())
          <flux:navlist.item icon="banknotes" :href="route('orders.sales')"
            :current="request()->routeIs('orders.sales')" wire:navigate>Mes ventes</flux:navlist.item>
        @endif
        <flux:navlist.item icon="chat-bubble-left-right" :href="route('messages.index')"
          :current="request()->routeIs('messages.index', 'conversations.start')" wire:navigate>Messages
        </flux:navlist.item>
        <flux:navlist.item icon="bell" :href="route('notifications.index')"
          :current="request()->routeIs('notifications.index')" wire:navigate>Notifications
        </flux:navlist.item>
        @can('access-backoffice')
          <flux:navlist.item icon="shield-check" :href="route('backoffice.dashboard')" wire:navigate>Back-office
          </flux:navlist.item>
        @endcan
      </flux:navlist.group>
    </flux:navlist>

    <flux:spacer />

    <flux:navlist variant="outline">
      <flux:navlist.item icon="arrow-left" :href="route('home')" wire:navigate>Retour au site</flux:navlist.item>
      <flux:navlist.item icon="question-mark-circle" :href="route('faq')" wire:navigate>Aide</flux:navlist.item>
    </flux:navlist>

    <!-- Desktop User Menu -->
    <flux:dropdown position="bottom" align="start">
      <flux:profile :name="auth()->user()->username" :initials="auth()->user()->initials()"
        icon-trailing="chevrons-up-down" />

      <flux:menu class="w-[220px]">
        <flux:menu.radio.group>
          <div class="p-0 text-sm font-normal">
            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
              <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                <span
                  class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                  {{ auth()->user()->initials() }}
                </span>
              </span>

              <div class="grid flex-1 text-left text-sm leading-tight">
                <span class="truncate font-semibold">{{ auth()->user()->username }}</span>
                <span class="truncate text-xs">{{ auth()->user()->email }}</span>
              </div>
            </div>
          </div>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <flux:menu.radio.group>
          <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Paramètres</flux:menu.item>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <form method="POST" action="{{ route('logout') }}" class="w-full">
          @csrf
          <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
            Se déconnecter
          </flux:menu.item>
        </form>
      </flux:menu>
    </flux:dropdown>
  </flux:sidebar>

  <!-- Mobile User Menu -->
  <flux:header class="lg:hidden">
    <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" />

    <flux:spacer />

    <flux:dropdown position="top" align="end">
      <flux:profile :initials="auth()->user()->initials()" icon-trailing="chevron-down" />

      <flux:menu>
        <flux:menu.radio.group>
          <div class="p-0 text-sm font-normal">
            <div class="flex items-center gap-2 px-1 py-1.5 text-left text-sm">
              <span class="relative flex h-8 w-8 shrink-0 overflow-hidden rounded-lg">
                <span
                  class="flex h-full w-full items-center justify-center rounded-lg bg-neutral-200 text-black dark:bg-neutral-700 dark:text-white">
                  {{ auth()->user()->initials() }}
                </span>
              </span>

              <div class="grid flex-1 text-left text-sm leading-tight">
                <span class="truncate font-semibold">{{ auth()->user()->username }}</span>
                <span class="truncate text-xs">{{ auth()->user()->email }}</span>
              </div>
            </div>
          </div>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <flux:menu.radio.group>
          <flux:menu.item href="/settings/profile" icon="cog" wire:navigate>Paramètres</flux:menu.item>
        </flux:menu.radio.group>

        <flux:menu.separator />

        <form method="POST" action="{{ route('logout') }}" class="w-full">
          @csrf
          <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full">
            Se déconnecter
          </flux:menu.item>
        </form>
      </flux:menu>
    </flux:dropdown>
  </flux:header>

  {{ $slot }}

  @fluxScripts
</body>

</html>
