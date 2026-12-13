{{--
  Layout du back-office de modération (tâche n° 31, maquette Figma 08) : barre sombre, menu latéral.
  Réservé à l'équipe (Gate « access-backoffice » sur le groupe de routes admin/).
  Pour un composant Livewire : #[Layout('components.layouts.backoffice')].
--}}
@props(['title' => null])

@php
  $pendingReports = App\Models\Report::query()->where('status', App\Enums\ReportStatus::Pending)->count();
  $openDisputes = App\Models\Dispute::query()->where('status', App\Enums\DisputeStatus::Open)->count();
  $openSupport = App\Models\SupportRequest::query()->where('status', 'open')->count();
  $links = [
      ['route' => 'backoffice.dashboard', 'label' => 'Tableau de bord'],
      ['route' => 'backoffice.reports', 'label' => "Signalements ({$pendingReports})"],
      ['route' => 'backoffice.disputes', 'label' => "Litiges ({$openDisputes})"],
      ['route' => 'backoffice.hidden', 'label' => 'Contenus masqués'],
      ['route' => 'backoffice.support', 'label' => "SAV ({$openSupport})"],
      ['route' => 'backoffice.users', 'label' => 'Utilisateurs'],
      ['route' => 'backoffice.logs', 'label' => 'Journal'],
  ];
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">

<head>
  @include('partials.head', [
      'title' => $title ? $title . ' · Back-office' : 'Back-office',
      'lightOnly' => true,
  ])
</head>

<body class="flex min-h-screen flex-col bg-white font-sans text-zinc-900 antialiased">
  <header class="flex h-[52px] items-center justify-between bg-zinc-900 px-4 text-white sm:px-8">
    <a href="{{ route('backoffice.dashboard') }}" class="font-display font-bold" wire:navigate>
      {{ config('app.name') }} · Back-office
    </a>
    <div class="flex items-center gap-4 text-sm">
      <span class="hidden sm:inline">{{ auth()->user()->role->label() }} : {{ auth()->user()->username }}</span>
      <a href="{{ route('home') }}" class="underline-offset-2 hover:underline">Retour au site</a>
    </div>
  </header>

  <div class="flex flex-1 flex-col md:flex-row">
    <nav aria-label="Back-office" class="bg-brand-soft shrink-0 p-4 md:w-[260px]">
      <ul class="flex gap-1 overflow-x-auto text-sm md:flex-col">
        @foreach ($links as $link)
          @if (Route::has($link['route']))
            <li>
              <a href="{{ route($link['route']) }}" wire:navigate @class([
                  'block whitespace-nowrap rounded-md px-3 py-2',
                  'bg-white font-semibold shadow-sm' => request()->routeIs($link['route']),
                  'hover:bg-white/60' => !request()->routeIs($link['route']),
              ])
                @if (request()->routeIs($link['route'])) aria-current="page" @endif>{{ $link['label'] }}</a>
            </li>
          @endif
        @endforeach
      </ul>
    </nav>

    <main id="contenu" class="min-w-0 flex-1 px-4 py-8 sm:px-10">
      {{ $slot }}
    </main>
  </div>

  @fluxScripts
</body>

</html>
