<?php

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Services\Cart;
use App\Services\OrderPricing;
use App\Services\PriceQuote;
use App\Support\Money;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Fiche annonce (tâche n° 18, US-03) : galerie photos, informations standardisées, prix détaillé,
 * encart vendeur, annonces de la même carte. Publique, visiteurs compris.
 * Sous l'annonce : les questions et commentaires (listings.comments).
 */
new #[Layout('components.layouts.public')] class extends Component {
    /** L'annonce ne peut pas être changée depuis le navigateur (#[Locked]) : seule l'adresse la choisit. */
    #[Locked]
    public Listing $listing;

    public function mount(Listing $listing, string $slug): void
    {
        // Annonce retirée ou masquée : visible de son vendeur et de l'équipe seulement (ListingPolicy::view).
        // 404 plutôt que 403 pour les autres : on ne révèle pas qu'elle existe.
        abort_unless(Gate::allows('view', $listing), 404);

        $listing->load(['card.set', 'seller', 'photos']);

        // Adresse canonique : /annonces/12-mauvais-nom redirige (301) vers /annonces/12-dracaufeu-set-de-base-4.
        // Une seule adresse par annonce, ce que demandent les moteurs de recherche.
        if ($slug !== $listing->slug()) {
            throw new HttpResponseException(redirect($listing->url(), 301));
        }

        $this->listing = $listing;
    }

    public function rendering(View $view): void
    {
        $title = $this->listing->card->title();
        $image = $this->gallery()[0]['full'] ?? null;

        $view->title($title . ' · ' . $this->listing->formattedPrice());
        $view->layoutData([
            'description' => "{$title}, {$this->listing->conditionLabel()}, {$this->listing->edition->label()}, {$this->listing->language->label()} : {$this->listing->formattedPrice()}. Paiement bloqué jusqu'à la réception.",
            'image' => $image ? url($image) : null,
        ]);
    }

    /**
     * Prix détaillé si l'on achète cette carte seule : port et frais de protection (RG-14, RG-15).
     */
    #[Computed]
    public function quote(): PriceQuote
    {
        return app(OrderPricing::class)->quote([$this->listing]);
    }

    /**
     * Encart vendeur : nombre de ventes (annonces vendues).
     */
    #[Computed]
    public function sellerSales(): int
    {
        return $this->listing->seller->listings()->where('status', ListingStatus::Sold)->count();
    }

    /**
     * « Autres annonces de cette carte » : même carte de référence, encore en vente.
     * C'est l'intérêt du catalogue standardisé : comparer les exemplaires d'une même carte.
     *
     * @return Collection<int, Listing>
     */
    #[Computed]
    public function similarListings(): Collection
    {
        return Listing::query()
            ->where('card_id', $this->listing->card_id)
            ->whereKeyNot($this->listing->id)
            ->where('status', ListingStatus::Available)
            ->with(['card.set', 'seller' => fn($seller) => $seller->withRating(), 'photos' => fn($photos) => $photos->where('position', 1)])
            ->latest()
            ->limit(4)
            ->get();
    }

    /**
     * Images de la galerie : les photos du vendeur, ou l'image officielle de la carte à défaut.
     *
     * @return list<array{full: string, thumb: string, alt: string}>
     */
    public function gallery(): array
    {
        $title = $this->listing->card->title();
        $labels = [1 => 'recto', 2 => 'verso'];

        $photos = $this->listing->photos
            ->map(
                fn($photo) => [
                    'full' => $photo->url(),
                    'thumb' => $photo->thumbnailUrl(),
                    'alt' => 'Photo ' . ($labels[$photo->position] ?? 'n° ' . $photo->position) . ' de l\'annonce : ' . $title,
                ],
            )
            ->values()
            ->all();

        if ($photos === [] && $this->listing->card->image) {
            $photos[] = ['full' => $this->listing->card->imageUrl('high'), 'thumb' => $this->listing->card->imageUrl('low'), 'alt' => $title];
        }

        return $photos;
    }

    /**
     * Ajouter au panier (tâche n° 21) : un visiteur est d'abord invité à se connecter, puis revient ici.
     * Le droit d'acheter (ListingPolicy::buy : pas sa propre annonce, annonce disponible, email vérifié,
     * compte non suspendu) est vérifié ici, puis de nouveau au paiement.
     */
    public function addToCart(Cart $cart): void
    {
        if (!auth()->check()) {
            session()->put('url.intended', $this->listing->url());
            $this->redirectRoute('login', navigate: true);

            return;
        }

        $this->authorize('buy', $this->listing);

        $cart->add($this->listing);
    }

    /**
     * Message affiché quand l'annonce n'est pas en vente.
     */
    public function statusNotice(): ?string
    {
        return match ($this->listing->status) {
            ListingStatus::Available => null,
            ListingStatus::Reserved => 'Cette carte est en cours d\'achat par un autre membre. Elle redeviendra disponible si le paiement n\'aboutit pas.',
            ListingStatus::Sold => 'Cette carte a été vendue.',
            ListingStatus::Withdrawn => 'Vous avez retiré cette annonce de la vente : vous seul la voyez.',
            ListingStatus::Hidden => 'Cette annonce a été masquée par la modération : elle n\'est plus visible du public.',
        };
    }
}; ?>

@php
  $card = $listing->card;
  $seller = $listing->seller;
  $quote = $this->quote;
  $gallery = $this->gallery();
  $isOwner = auth()->id() === $listing->seller_id;
@endphp

<div class="max-w-page mx-auto w-full px-4 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="pt-6 text-[13px] text-zinc-500 md:pt-10">
    <a href="{{ route('home') }}" class="hover:text-brand" wire:navigate>Accueil</a> /
    <a href="{{ route('catalog.sets') }}" class="hover:text-brand" wire:navigate>Extensions</a> /
    <a href="{{ $card->set->url() }}" class="hover:text-brand" wire:navigate>{{ $card->set->displayName() }}</a> /
    <a href="{{ $card->url() }}" class="hover:text-brand" wire:navigate>{{ $card->displayName() }}
      {{ $card->number }}</a> /
    <span aria-current="page">Annonce</span>
  </nav>

  <div class="grid gap-6 pb-10 pt-6 md:grid-cols-2 md:gap-12">
    {{-- Galerie : photo principale + vignettes ; un clic sur la photo l'agrandit (Alpine.js) --}}
    <section aria-label="Photos de la carte" x-data="{
        photos: @js($gallery),
        current: 0,
        zoomed: false,
        show(index) { this.current = (index + this.photos.length) % this.photos.length },
    }" x-on:keydown.escape.window="zoomed = false"
      x-on:keydown.arrow-right.window="zoomed && show(current + 1)"
      x-on:keydown.arrow-left.window="zoomed && show(current - 1)" class="min-w-0 space-y-3">
      @if ($gallery === [])
        <div
          class="flex aspect-square items-center justify-center rounded-md border border-zinc-200 bg-zinc-100 text-xs text-zinc-500">
          Pas de photo
        </div>
      @else
        <button type="button" x-on:click="zoomed = true"
          class="focus-visible:ring-brand block aspect-square w-full cursor-zoom-in overflow-hidden rounded-md border border-zinc-200 bg-zinc-100 focus-visible:outline-none focus-visible:ring-2"
          aria-label="Agrandir la photo">
          {{-- Première photo rendue côté serveur : visible même avant le démarrage d'Alpine --}}
          <img src="{{ $gallery[0]['full'] }}" alt="{{ $gallery[0]['alt'] }}" x-bind:src="photos[current].full"
            x-bind:alt="photos[current].alt" class="size-full object-contain">
        </button>

        @if (count($gallery) > 1)
          <ul class="grid grid-cols-4 gap-3">
            @foreach ($gallery as $index => $photo)
              <li>
                <button type="button" x-on:click="show({{ $index }})"
                  x-bind:class="current === {{ $index }} ? 'ring-2 ring-brand' : ''"
                  class="block aspect-square w-full overflow-hidden rounded-md border border-zinc-200 bg-zinc-100"
                  aria-label="Afficher la photo {{ $index + 1 }} sur {{ count($gallery) }}">
                  <img src="{{ $photo['thumb'] }}" alt="" loading="lazy" class="size-full object-cover">
                </button>
              </li>
            @endforeach
          </ul>
        @endif

        {{-- Agrandissement plein écran : Échap pour fermer, flèches pour naviguer --}}
        <div x-show="zoomed" x-cloak x-transition.opacity role="dialog" aria-modal="true" aria-label="Photo agrandie"
          x-on:click.self="zoomed = false" x-trap.noscroll="zoomed"
          class="fixed inset-0 z-50 flex items-center justify-center bg-zinc-950/90 p-4">
          <img x-bind:src="photos[current].full" x-bind:alt="photos[current].alt"
            class="max-h-full max-w-full object-contain">
          <button type="button" x-on:click="zoomed = false"
            class="absolute right-4 top-4 rounded-full bg-white/10 px-3 py-1 text-sm text-white hover:bg-white/20">
            Fermer ✕
          </button>
          <template x-if="photos.length > 1">
            <div>
              <button type="button" x-on:click="show(current - 1)" aria-label="Photo précédente"
                class="absolute left-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-2 text-2xl text-white hover:bg-white/20">‹</button>
              <button type="button" x-on:click="show(current + 1)" aria-label="Photo suivante"
                class="absolute right-4 top-1/2 -translate-y-1/2 rounded-full bg-white/10 px-4 py-2 text-2xl text-white hover:bg-white/20">›</button>
            </div>
          </template>
        </div>
      @endif
    </section>

    {{-- Informations et achat --}}
    <div class="flex min-w-0 flex-col items-start gap-4">
      <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">{{ $card->title() }}</h1>

      <ul class="flex flex-wrap gap-2" aria-label="Caractéristiques de l'exemplaire">
        <li><x-badge tone="success">{{ $listing->conditionLabel() }}</x-badge></li>
        <li>
          <x-badge :tone="$listing->edition === App\Enums\Edition::FirstEdition ? 'highlight' : 'neutral'">
            {{ $listing->edition->label() }}
          </x-badge>
        </li>
        <li><x-badge>{{ $listing->language->label() }}</x-badge></li>
        @if ($card->rarity)
          <li><x-badge tone="brand">{{ $card->rarity->label() }}</x-badge></li>
        @endif
      </ul>

      <p class="font-display text-brand text-[28px] font-bold sm:text-[32px]">{{ $listing->formattedPrice() }}</p>

      <p class="text-sm text-zinc-500">
        + port {{ Money::format($quote->shippingFee) }} ({{ Str::lower($quote->shippingMethod->label()) }})
        + protection acheteur {{ Money::format($quote->protectionFee) }}
      </p>

      @if ($notice = $this->statusNotice())
        <p class="w-full rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900"
          role="status">
          {{ $notice }}
        </p>
      @endif

      <div class="flex w-full flex-col gap-3 sm:w-auto sm:flex-row">
        @if ($isOwner)
          @can('update', $listing)
            <flux:button variant="primary" :href="route('listings.edit', $listing)" wire:navigate>
              Modifier mon annonce
            </flux:button>
          @endcan
          <flux:button :href="route('listings.mine')" wire:navigate>Mes annonces</flux:button>
        @else
          @if (app(Cart::class)->contains($listing))
            <flux:button variant="primary" icon="check" :href="route('cart')" wire:navigate>
              Dans votre panier · voir le panier
            </flux:button>
          @elseif (auth()->guest() || auth()->user()->can('buy', $listing))
            <flux:button variant="primary" icon="shopping-cart" wire:click="addToCart">Ajouter au panier</flux:button>
          @elseif (!auth()->user()->hasVerifiedEmail() && $listing->status === App\Enums\ListingStatus::Available)
            <p class="text-sm text-zinc-500">Vérifiez votre adresse email pour pouvoir acheter.</p>
          @endif
          {{-- Visiteur : le lien mène à la connexion, puis à la conversation (parcours acheteur) --}}
          @if (auth()->guest()
                  ? $listing->status === App\Enums\ListingStatus::Available
                  : auth()->user()->can('create', [App\Models\Conversation::class, $listing]))
            <flux:button :href="route('conversations.start', $listing)" wire:navigate>Contacter le vendeur</flux:button>
          @endif
        @endif
      </div>

      {{-- Encart vendeur --}}
      <section aria-label="Vendeur" class="w-full rounded-lg border border-zinc-200 bg-white p-6">
        <div class="flex items-center gap-3">
          <span
            class="bg-brand-muted text-brand flex size-12 shrink-0 items-center justify-center rounded-full font-semibold"
            aria-hidden="true">{{ $seller->initials() }}</span>
          <div class="min-w-0">
            <p class="truncate text-[15px] font-semibold text-zinc-900">{{ $seller->username }}</p>
            <p class="text-[13px] text-zinc-500">
              @if ($seller->ratingCount() > 0)
                <x-seller-rating :seller="$seller" :count="true" /> ·
              @endif
              {{ $this->sellerSales }} {{ $this->sellerSales > 1 ? 'ventes' : 'vente' }}
              · membre depuis {{ $seller->created_at->year }}
            </p>
          </div>
        </div>
        <a href="{{ route('users.show', $seller) }}"
          class="hover:text-brand mt-3 inline-block text-[13px] font-semibold" wire:navigate>Voir le profil du vendeur
          →</a>
      </section>

      <section class="bg-brand-soft w-full rounded-lg border border-zinc-200 p-6">
        <h2 class="font-sans text-sm font-semibold text-zinc-900">Paiement sécurisé</h2>
        <p class="mt-1.5 text-[13px] text-zinc-500">
          Votre argent est bloqué par la plateforme et versé au vendeur seulement quand vous confirmez la réception.
        </p>
      </section>

      {{-- Visiteur : le lien mène à la connexion, puis au formulaire. L'équipe masque directement. --}}
      @if (auth()->guest() ||
              auth()->user()->can('create', [App\Models\Report::class, $listing]))
        <a href="{{ route('reports.create', $listing) }}" class="hover:text-brand text-[13px] text-zinc-500"
          wire:navigate>
          Signaler cette annonce
        </a>
      @endif
      @can('hide', $listing)
        <livewire:moderation.hide :content="$listing" />
      @endcan
    </div>
  </div>

  @if (filled($listing->description))
    <section class="pb-10">
      <h2 class="text-xl font-bold text-zinc-900">Description</h2>
      {{-- Texte du vendeur : échappé par {{ }}, retours à la ligne conservés par CSS (jamais nl2br + {!! !!}) --}}
      <p class="mt-6 whitespace-pre-line text-sm text-zinc-900">{{ $listing->description }}</p>
    </section>
  @endif

  <livewire:listings.comments :listing="$listing" />

  @if ($this->similarListings->isNotEmpty())
    <section class="py-10">
      <h2 class="text-xl font-bold text-zinc-900">Autres annonces de cette carte</h2>
      <div class="mt-6 grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($this->similarListings as $similar)
          <x-listing-card :listing="$similar" :href="$similar->url()" wire:key="similar-{{ $similar->id }}" />
        @endforeach
      </div>
    </section>
  @endif
</div>
