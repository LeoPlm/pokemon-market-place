<?php

use App\Enums\ListingStatus;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use App\Support\Money;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Page d'une carte de référence (tâche n° 15, US-01) : image, rareté, numéro et toutes les annonces
 * en vente de cette carte, triées par prix, avec le prix minimum. C'est le cœur du catalogue
 * standardisé : comparer les exemplaires d'une même carte. Publique, visiteurs compris.
 */
new #[Layout('components.layouts.public')] class extends Component {
    /** La carte ne peut pas être changée depuis le navigateur (#[Locked]) : seule l'adresse la choisit. */
    #[Locked]
    public Card $card;

    public function mount(Set $set, string $slug): void
    {
        // /extensions/base-set/dracaufeu-4 : le numéro en fin d'adresse retrouve la carte dans l'extension
        $model = $set->cards()->where('number', Str::afterLast($slug, '-'))->first();

        abort_if($model === null, 404);

        $model->setRelation('set', $set);

        // Adresse canonique : /extensions/base-set/pikachu-4 redirige (301) vers /extensions/base-set/dracaufeu-4
        if ($slug !== $model->slug()) {
            throw new HttpResponseException(redirect($model->url(), 301));
        }

        $this->card = $model;
    }

    public function rendering(View $view): void
    {
        $view->title($this->card->title());
        $view->layoutData([
            'description' => "{$this->card->title()} : comparez l'état, l'édition, la langue et le prix de tous les exemplaires en vente.",
            'image' => $this->card->imageUrl('high'),
        ]);
    }

    /**
     * Annonces en vente de cette carte, de la moins chère à la plus chère.
     * Tout ce qu'affiche la carte d'annonce est chargé à l'avance : pas de requête par annonce (N+1).
     *
     * @return Collection<int, Listing>
     */
    #[Computed]
    public function listings(): Collection
    {
        return $this->card
            ->listings()
            ->where('status', ListingStatus::Available)
            ->with(['seller' => fn($seller) => $seller->withRating(), 'photos' => fn($photos) => $photos->where('position', 1)])
            ->orderBy('price')
            ->oldest()
            ->get()
            // La carte et son extension sont déjà chargées : on les réutilise au lieu de les relire
            ->each(fn(Listing $listing) => $listing->setRelation('card', $this->card));
    }
}; ?>

@php
  $set = $card->set;
  $listings = $this->listings;
  $minPrice = $listings->min('price');
@endphp

<div class="max-w-page mx-auto w-full px-4 pb-16 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="pt-6 text-[13px] text-zinc-500 md:pt-10">
    <a href="{{ route('home') }}" class="hover:text-brand" wire:navigate>Accueil</a> /
    <a href="{{ route('catalog.sets') }}" class="hover:text-brand" wire:navigate>Extensions</a> /
    <a href="{{ $set->url() }}" class="hover:text-brand" wire:navigate>{{ $set->displayName() }}</a> /
    <span aria-current="page">{{ $card->displayName() }} {{ $card->number }}</span>
  </nav>

  <div class="grid gap-6 pb-10 pt-6 md:grid-cols-[minmax(0,320px)_1fr] md:gap-12">
    <div class="mx-auto aspect-[5/7] w-full max-w-80 rounded-lg bg-zinc-100 p-3">
      @if ($card->image)
        <img src="{{ $card->imageUrl('high') }}" alt="{{ $card->title() }}" class="size-full object-contain">
      @endif
    </div>

    <div class="flex min-w-0 flex-col items-start gap-4">
      <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">{{ $card->title() }}</h1>

      @if ($card->name_fr && $card->name_fr !== $card->name)
        <p class="-mt-2 text-sm text-zinc-500">Nom anglais : {{ $card->name }}</p>
      @endif

      <ul class="flex flex-wrap gap-2" aria-label="Caractéristiques de la carte">
        @if ($card->rarity)
          <li><x-badge tone="brand">{{ $card->rarity->label() }}</x-badge></li>
        @endif
        <li><x-badge>n° {{ $card->number }}</x-badge></li>
        <li><x-badge>{{ $set->displayName() }}</x-badge></li>
      </ul>

      @if ($minPrice !== null)
        <div>
          <p class="text-sm text-zinc-500">
            {{ trans_choice(':count annonce en vente, à partir de|:count annonces en vente, à partir de', $listings->count()) }}
          </p>
          <p class="font-display text-brand text-[28px] font-bold sm:text-[32px]">{{ Money::format($minPrice) }}</p>
        </div>
      @else
        <p class="text-sm text-zinc-500">Aucun exemplaire de cette carte n'est en vente pour le moment.</p>
      @endif

      @if (auth()->guest() || auth()->user()->can('create', App\Models\Listing::class))
        <flux:button :href="route('listings.create')" wire:navigate>Vendre cette carte</flux:button>
      @endif

      <section class="bg-brand-soft w-full rounded-lg border border-zinc-200 p-6">
        <h2 class="font-sans text-sm font-semibold text-zinc-900">Une fiche, plusieurs exemplaires</h2>
        <p class="mt-1.5 text-[13px] text-zinc-500">
          Chaque annonce ci-dessous est un exemplaire réel de cette carte : comparez l'état, l'édition, la langue et le
          prix avant de choisir.
        </p>
      </section>
    </div>
  </div>

  <section aria-labelledby="annonces">
    <h2 id="annonces" class="text-xl font-bold text-zinc-900">Annonces de cette carte</h2>

    @if ($listings->isEmpty())
      <p class="mt-6 rounded-lg border border-zinc-200 bg-zinc-50 px-6 py-10 text-center text-sm text-zinc-500">
        Pas encore d'annonce. Revenez bientôt, ou parcourez les autres cartes de
        <a href="{{ $set->url() }}" class="text-brand font-semibold hover:underline"
          wire:navigate>{{ $set->displayName() }}</a>.
      </p>
    @else
      <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($listings as $listing)
          <x-listing-card :listing="$listing" :href="$listing->url()" wire:key="listing-{{ $listing->id }}" />
        @endforeach
      </div>
    @endif
  </section>
</div>
