<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Review;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Profil public d'un membre (tâche n° 14, RG-29) : note moyenne, ventes, annonces en vente et avis reçus.
 * N'affiche que le pseudo : ni nom, ni email, ni adresse. Un compte supprimé n'a plus de profil.
 */
new #[Layout('components.layouts.public')] class extends Component {
    use WithPagination;

    #[Locked]
    public User $user;

    public function mount(User $user): void
    {
        abort_if($user->isAnonymized(), 404);

        $this->user = $user;
    }

    public function rendering(View $view): void
    {
        $view->title('Profil de ' . $this->user->username);
        $view->layoutData(['description' => "Annonces et avis de {$this->user->username}, vendeur de cartes Pokémon de 1ʳᵉ génération."]);
    }

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    #[Computed]
    public function listings(): LengthAwarePaginator
    {
        return $this->user
            ->listings()
            ->where('status', ListingStatus::Available)
            ->with(['card.set', 'photos' => fn($photos) => $photos->where('position', 1)])
            ->latest()
            ->latest('id')
            ->paginate(8, pageName: 'annonces')
            // Le vendeur est déjà chargé : on le réutilise au lieu de le relire (et sa note avec)
            ->through(fn(Listing $listing) => $listing->setRelation('seller', $this->user));
    }

    /**
     * @return LengthAwarePaginator<int, Review>
     */
    #[Computed]
    public function reviews(): LengthAwarePaginator
    {
        return Review::query()->receivedBy($this->user)->with('order.buyer')->latest()->latest('id')->paginate(5, pageName: 'avis');
    }

    #[Computed]
    public function sales(): int
    {
        return $this->user->listings()->where('status', ListingStatus::Sold)->count();
    }
}; ?>

<div class="max-w-page mx-auto w-full px-4 pb-16 sm:px-6">
  <header class="flex flex-wrap items-center gap-4 pb-8 pt-8 md:pt-10">
    <span
      class="bg-brand-muted text-brand font-display flex size-16 shrink-0 items-center justify-center rounded-full text-xl font-bold"
      aria-hidden="true">{{ $user->initials() }}</span>
    <div class="min-w-0">
      <h1 class="truncate text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">{{ $user->username }}</h1>
      <p class="mt-1 text-sm text-zinc-500">
        @if ($user->ratingCount() > 0)
          <x-seller-rating :seller="$user" :count="true" class="font-semibold text-zinc-900" /> ·
        @endif
        {{ $this->sales }} {{ $this->sales > 1 ? 'ventes' : 'vente' }} · membre depuis {{ $user->created_at->year }}
      </p>
    </div>
    @if (auth()->id() === $user->id)
      <flux:button :href="route('settings.profile')" class="sm:ml-auto" wire:navigate>Modifier mon profil</flux:button>
    @endif
  </header>

  <section aria-labelledby="annonces">
    <h2 id="annonces" class="text-xl font-bold text-zinc-900">Annonces en vente ({{ $this->listings->total() }})</h2>
    @if ($this->listings->isEmpty())
      <p class="mt-4 text-sm text-zinc-500">Aucune annonce en vente pour le moment.</p>
    @else
      <div class="mt-6 grid grid-cols-2 gap-4 lg:grid-cols-4 lg:gap-6">
        @foreach ($this->listings as $listing)
          <x-listing-card :listing="$listing" :href="$listing->url()" wire:key="listing-{{ $listing->id }}" />
        @endforeach
      </div>
      <div class="mt-6">{{ $this->listings->links() }}</div>
    @endif
  </section>

  <section aria-labelledby="avis" class="mt-10">
    <h2 id="avis" class="text-xl font-bold text-zinc-900">Avis reçus ({{ $this->reviews->total() }})</h2>
    @if ($this->reviews->isEmpty())
      <p class="mt-4 text-sm text-zinc-500">Pas encore d'avis.</p>
    @else
      <ul class="mt-4 max-w-3xl divide-y divide-zinc-200">
        @foreach ($this->reviews as $review)
          <li wire:key="item-{{ $review->id }}" class="py-5">
            <livewire:reviews.card :review="$review" :key="'review-' . $review->id" />
          </li>
        @endforeach
      </ul>
      <div class="mt-4">{{ $this->reviews->links() }}</div>
    @endif
  </section>
</div>
