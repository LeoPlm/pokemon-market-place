<?php

use App\Enums\ListingStatus;
use App\Models\Set;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Liste des extensions (tâche n° 15, US-01) : logo, nombre de cartes, nombre d'annonces en vente.
 * Publique, visiteurs compris.
 */
new #[Layout('components.layouts.public')] class extends Component {
    public function rendering(View $view): void
    {
        $view->title('Extensions');
    }

    /**
     * Les extensions dans l'ordre de sortie, avec leurs compteurs : une seule requête (withCount),
     * pas une requête par extension.
     *
     * @return Collection<int, Set>
     */
    #[Computed]
    public function sets(): Collection
    {
        return Set::query()
            ->withCount(['cards', 'listings as available_listings_count' => fn($listings) => $listings->where('listings.status', ListingStatus::Available)])
            ->orderBy('released_at')
            ->get();
    }
}; ?>

<div class="max-w-page mx-auto w-full px-4 pb-16 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="pt-6 text-[13px] text-zinc-500 md:pt-10">
    <a href="{{ route('home') }}" class="hover:text-brand" wire:navigate>Accueil</a> /
    <span aria-current="page">Extensions</span>
  </nav>

  <header class="pb-8 pt-6">
    <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">Extensions 1ʳᵉ génération</h1>
    <p class="mt-2 text-sm text-zinc-500">
      Parcourez le catalogue par extension, puis choisissez une carte pour comparer toutes ses annonces.
    </p>
  </header>

  @if ($this->sets->isEmpty())
    <p class="rounded-lg border border-zinc-200 bg-zinc-50 px-6 py-10 text-center text-sm text-zinc-500">
      Le catalogue n'est pas encore chargé.
    </p>
  @else
    <ul class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
      @foreach ($this->sets as $set)
        <li wire:key="set-{{ $set->id }}">
          <article
            class="group relative flex h-full flex-col overflow-hidden rounded-lg border border-zinc-200 bg-white transition hover:shadow-md">
            <div class="flex h-32 items-center justify-center bg-zinc-50 p-6">
              @if ($set->logo)
                <img src="{{ $set->logo }}" alt="Logo de l'extension {{ $set->displayName() }}" loading="lazy"
                  class="max-h-full max-w-full object-contain">
              @else
                <span class="font-display text-brand text-xl font-bold">{{ $set->displayName() }}</span>
              @endif
            </div>

            <div class="flex flex-1 flex-col gap-1.5 px-4 pb-4 pt-3">
              <h2 class="font-sans text-[15px] font-semibold text-zinc-900">
                {{-- Le lien couvre toute la carte (after:absolute), tout en restant un seul lien pour les lecteurs d'écran --}}
                <a href="{{ $set->url() }}" class="after:absolute after:inset-0" wire:navigate>
                  {{ $set->displayName() }}
                </a>
              </h2>
              @if ($set->released_at)
                <p class="text-xs text-zinc-500">Sortie en {{ $set->released_at->year }}</p>
              @endif
              <p class="mt-auto pt-2 text-[13px] text-zinc-700">
                {{ $set->cards_count }} cartes ·
                <span
                  @class([
                      'text-brand font-semibold' => $set->available_listings_count > 0,
                  ])>{{ trans_choice(':count annonce|:count annonces', $set->available_listings_count) }}</span>
              </p>
            </div>
          </article>
        </li>
      @endforeach
    </ul>
  @endif
</div>
