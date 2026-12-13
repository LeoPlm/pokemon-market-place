<?php

use App\Models\Listing;
use App\Models\Set;
use App\Queries\ListingSearch;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Accueil (tâche n° 27, maquettes 01 desktop et mobile) : recherche, extensions, dernières annonces, fonctionnement.
 */
new #[Layout('components.layouts.public')] class extends Component {
    public function rendering(View $view): void
    {
        $view->layoutData(['description' => 'Achetez et vendez des cartes Pokémon de 1ʳᵉ génération entre particuliers : fiches standardisées et paiement bloqué jusqu\'à la réception de la carte.']);
    }

    /**
     * Les plus anciennes d'abord, celles qui ont un logo en priorité.
     *
     * @return Collection<int, Set>
     */
    #[Computed]
    public function sets(): Collection
    {
        return Set::query()->orderByRaw('logo is null')->orderBy('released_at')->orderBy('id')->limit(6)->get();
    }

    /**
     * Les 4 annonces les plus récentes : la recherche sans filtre, déjà triée et chargée pour la carte d'annonce.
     *
     * @return Collection<int, Listing>
     */
    #[Computed]
    public function latestListings(): Collection
    {
        return new ListingSearch()->query()->limit(4)->get();
    }
}; ?>

<div>
  <section class="bg-brand-soft">
    <div
      class="max-w-page mx-auto flex w-full flex-col gap-4 px-4 py-8 sm:px-6 md:items-center md:gap-5 md:py-[72px] md:text-center">
      <h1 class="text-2xl font-bold text-zinc-900 sm:text-3xl lg:text-[40px] lg:leading-[51px]">Achetez et vendez vos
        cartes Pokémon 1ʳᵉ génération</h1>
      <p class="text-[15px] text-zinc-500 md:text-lg md:leading-[22px]">
        Paiement sécurisé : votre argent est bloqué jusqu'à la réception de la carte.
      </p>
      <form action="{{ route('search') }}" method="GET" role="search"
        class="flex w-full flex-col gap-4 md:max-w-[693px] md:flex-row md:items-center md:gap-3">
        <label for="hero-search" class="sr-only">Rechercher une carte</label>
        <flux:input id="hero-search" name="q" type="search" placeholder="Dracaufeu, Set de Base, Team Rocket…"
          class="flex-1" />
        <flux:button type="submit" variant="primary">Rechercher</flux:button>
      </form>

      {{-- Même règle que le header : un visiteur est invité à se connecter, un acheteur va activer son compte vendeur --}}
      @if (auth()->guest() || auth()->user()->canTrade())
        @php($sellRoute = auth()->check() && auth()->user()->cannot('create', App\Models\Listing::class) ? 'settings.seller' : 'listings.create')
        <flux:button :href="route($sellRoute)" class="!border-brand w-full md:w-auto" wire:navigate>Vendre une carte
        </flux:button>
      @endif
    </div>
  </section>

  @if ($this->sets->isNotEmpty())
    <section class="max-w-page mx-auto w-full px-4 pt-6 sm:px-6 md:py-10" aria-labelledby="extensions">
      <div class="flex items-baseline justify-between gap-4">
        <h2 id="extensions" class="text-lg font-bold text-zinc-900 md:text-2xl">Extensions</h2>
        <a href="{{ route('catalog.sets') }}" class="hover:text-brand text-sm font-semibold" wire:navigate>Voir toutes
          les extensions →</a>
      </div>

      {{-- Mobile : pastilles qui défilent ; à partir de la tablette : cartes avec le logo (une seule liste) --}}
      <ul
        class="-mx-4 mt-3 flex gap-2 overflow-x-auto px-4 pb-1 md:mx-0 md:mt-6 md:grid md:grid-cols-3 md:gap-6 md:overflow-visible md:px-0 lg:grid-cols-6 lg:gap-[31px]">
        @foreach ($this->sets as $set)
          <li wire:key="set-{{ $set->id }}" class="shrink-0">
            <a href="{{ $set->url() }}" wire:navigate
              class="hover:border-brand flex flex-col items-center rounded-full border border-zinc-200 bg-white px-2.5 py-1.5 text-center text-xs transition md:rounded-lg md:p-4 md:text-sm md:font-semibold">
              <span class="hidden h-16 w-full items-center justify-center rounded-md bg-zinc-100 p-2 md:mb-2 md:flex">
                @if ($set->logo)
                  <img src="{{ $set->logo }}" alt="" loading="lazy"
                    class="max-h-full max-w-full object-contain">
                @endif
              </span>
              {{ $set->displayName() }}
            </a>
          </li>
        @endforeach
      </ul>
    </section>
  @endif

  <section class="max-w-page mx-auto w-full px-4 py-6 sm:px-6 md:py-10" aria-labelledby="annonces">
    <div class="flex items-baseline justify-between gap-4">
      <h2 id="annonces" class="text-lg font-bold text-zinc-900 md:text-2xl">Dernières annonces</h2>
      <a href="{{ route('search') }}" class="hover:text-brand text-right text-sm font-semibold" wire:navigate>Voir
        toutes les annonces →</a>
    </div>

    @if ($this->latestListings->isEmpty())
      <p class="mt-6 rounded-lg border border-zinc-200 bg-zinc-50 px-6 py-10 text-center text-sm text-zinc-500">
        Aucune annonce pour le moment : soyez la première personne à vendre une carte.
      </p>
    @else
      <div class="mt-3 grid grid-cols-2 gap-4 md:mt-6 lg:grid-cols-4 lg:gap-[26px]">
        @foreach ($this->latestListings as $listing)
          <x-listing-card :listing="$listing" :href="$listing->url()" wire:key="listing-{{ $listing->id }}" />
        @endforeach
      </div>
    @endif
  </section>

  <section class="bg-brand-soft" aria-labelledby="fonctionnement">
    <div class="max-w-page mx-auto w-full px-4 py-6 sm:px-6 md:pb-16 md:pt-10">
      <h2 id="fonctionnement" class="text-lg font-bold text-zinc-900 md:text-2xl">Comment ça marche</h2>
      <ol class="mt-3 grid gap-4 md:mt-6 md:grid-cols-3 md:gap-6">
        @foreach ([['Trouvez votre carte', 'Filtrez par extension, rareté, état, édition et langue.'], ['Payez en toute sécurité', 'L\'argent est conservé par la plateforme, pas par le vendeur.'], ['Recevez, confirmez, notez', 'Le vendeur est payé quand vous confirmez la réception.']] as $i => [$title, $text])
          <li class="rounded-lg border border-zinc-200 bg-white p-4 md:p-6">
            <h3 class="font-sans text-sm font-semibold text-zinc-900 md:text-base">{{ $i + 1 }}.
              {{ $title }}</h3>
            <p class="mt-1 text-[13px] text-zinc-500 md:mt-2 md:text-sm">{{ $text }}</p>
          </li>
        @endforeach
      </ol>
      <a href="{{ route('how-it-works') }}" class="hover:text-brand mt-4 inline-block text-sm font-semibold"
        wire:navigate>En savoir plus →</a>
    </div>
  </section>
</div>
