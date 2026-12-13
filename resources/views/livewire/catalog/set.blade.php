<?php

use App\Enums\ListingStatus;
use App\Models\Card;
use App\Models\Set;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;

/*
 * Page d'une extension (tâche n° 15, US-01) : grille de ses cartes, avec pour chacune le nombre
 * d'annonces en vente et le prix le plus bas. Publique, visiteurs compris.
 */
new #[Layout('components.layouts.public')] class extends Component {
    /** L'extension ne peut pas être changée depuis le navigateur (#[Locked]) : seule l'adresse la choisit. */
    #[Locked]
    public Set $set;

    /** Option « En vente uniquement », reflétée dans l'adresse (?en-vente=1) pour pouvoir la partager. */
    #[Url(as: 'en-vente')]
    public bool $onlyAvailable = false;

    public function mount(Set $set): void
    {
        $this->set = $set;
    }

    public function rendering(View $view): void
    {
        $view->title('Extension ' . $this->set->displayName());
    }

    /**
     * Cartes de l'extension, chacune avec son nombre d'annonces en vente et son prix minimum.
     * withCount et withMin : deux sous-requêtes dans la même requête SQL, pas une requête par carte (N+1).
     *
     * @return Collection<int, Card>
     */
    #[Computed]
    public function cards(): Collection
    {
        $available = fn($listings) => $listings->where('status', ListingStatus::Available);

        $cards = $this->set
            ->cards()
            ->withCount(['listings as available_listings_count' => $available])
            ->withMin(['listings as min_price' => $available], 'price')
            ->when($this->onlyAvailable, fn($cards) => $cards->whereHas('listings', $available))
            ->get();

        // Le numéro est stocké en texte : le tri « naturel » range 2 avant 10, comme dans le classeur
        return $cards->sortBy('number', SORT_NATURAL)->values();
    }

    #[Computed]
    public function availableListingsCount(): int
    {
        return $this->set->listings()->where('listings.status', ListingStatus::Available)->count();
    }
}; ?>

<div class="max-w-page mx-auto w-full px-4 pb-16 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="pt-6 text-[13px] text-zinc-500 md:pt-10">
    <a href="{{ route('home') }}" class="hover:text-brand" wire:navigate>Accueil</a> /
    <a href="{{ route('catalog.sets') }}" class="hover:text-brand" wire:navigate>Extensions</a> /
    <span aria-current="page">{{ $set->displayName() }}</span>
  </nav>

  <header class="flex flex-col gap-6 pb-8 pt-6 sm:flex-row sm:items-center">
    @if ($set->logo)
      <img src="{{ $set->logo }}" alt="Logo de l'extension {{ $set->displayName() }}"
        class="h-20 w-auto max-w-56 object-contain">
    @endif
    <div>
      <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">{{ $set->displayName() }}</h1>
      <p class="mt-2 text-sm text-zinc-500">
        @if ($set->released_at)
          Sortie en {{ $set->released_at->year }} ·
        @endif
        {{ $set->cards()->count() }} cartes ·
        {{ trans_choice(':count annonce en vente|:count annonces en vente', $this->availableListingsCount) }}
      </p>
    </div>
  </header>

  <div class="flex items-center justify-between gap-4 border-t border-zinc-200 py-4">
    <p class="text-sm text-zinc-500" aria-live="polite">
      {{ trans_choice(':count carte affichée|:count cartes affichées', $this->cards->count()) }}
    </p>
    <flux:switch wire:model.live="onlyAvailable" label="En vente uniquement" align="left" />
  </div>

  @if ($this->cards->isEmpty())
    <div class="rounded-lg border border-zinc-200 bg-zinc-50 px-6 py-10 text-center">
      <p class="text-sm text-zinc-500">
        {{ $onlyAvailable ? 'Aucune carte de cette extension n\'est en vente pour le moment.' : 'Aucune carte dans cette extension.' }}
      </p>
      @if ($onlyAvailable)
        <flux:button class="mt-4" size="sm" wire:click="$set('onlyAvailable', false)">Voir toutes les cartes
        </flux:button>
      @endif
    </div>
  @else
    <ul class="grid grid-cols-2 gap-4 sm:grid-cols-3 sm:gap-6 lg:grid-cols-5">
      @foreach ($this->cards as $card)
        @php($card->setRelation('set', $set))
        <li wire:key="card-{{ $card->id }}">
          <article
            class="group relative flex h-full flex-col overflow-hidden rounded-lg border border-zinc-200 bg-white transition hover:shadow-md">
            <div class="aspect-[5/7] bg-zinc-100 p-2">
              @if ($card->image)
                <img src="{{ $card->imageUrl('low') }}" alt="{{ $card->title() }}" loading="lazy"
                  class="size-full object-contain">
              @endif
            </div>

            <div class="flex flex-1 flex-col gap-1 px-3 pb-3 pt-2">
              <h2 class="truncate font-sans text-sm font-semibold text-zinc-900" title="{{ $card->displayName() }}">
                <a href="{{ $card->url() }}" class="after:absolute after:inset-0" wire:navigate>
                  {{ $card->displayName() }}
                </a>
              </h2>
              <p class="text-xs text-zinc-500">
                n° {{ $card->number }}@if ($card->rarity)
                  · {{ $card->rarity->label() }}
                @endif
              </p>
              <p class="mt-auto pt-1 text-xs">
                @if ($card->available_listings_count > 0)
                  <span
                    class="text-zinc-700">{{ trans_choice(':count annonce dès|:count annonces dès', $card->available_listings_count) }}</span>
                  <span class="font-display text-brand text-sm font-bold">{{ Money::format($card->min_price) }}</span>
                @else
                  <span class="text-zinc-400">Aucune annonce</span>
                @endif
              </p>
            </div>
          </article>
        </li>
      @endforeach
    </ul>
  @endif
</div>
