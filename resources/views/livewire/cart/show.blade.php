<?php

use App\Actions\Checkout\StartCheckout;
use App\Services\Cart;
use App\Services\CartGroup;
use App\Services\OrderPricing;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Stripe\Exception\ApiErrorException;

/*
 * Panier et récapitulatif (tâche n° 21, US-05, maquette « 05 Panier et récapitulatif »).
 * Les cartes sont regroupées par vendeur : chaque groupe est une commande, avec un seul port, payée à part (RG-18).
 * Les montants affichés viennent d'OrderPricing ; ceux du paiement sont recalculés côté serveur par StartCheckout.
 */
new #[Layout('components.layouts.public')] class extends Component {
    /** Commande affichée dans le récapitulatif (id du vendeur), dans l'adresse pour survivre à un rechargement. */
    #[Url(as: 'vendeur')]
    public ?int $sellerId = null;

    public string $firstName = '';
    public string $lastName = '';
    public string $address = '';
    public string $postalCode = '';
    public string $city = '';
    public string $country = 'FR';

    public bool $editingAddress = false;

    /**
     * Adresse de livraison pré-remplie avec celle du profil ; formulaire ouvert si elle est incomplète.
     */
    public function mount(): void
    {
        $user = auth()->user();

        $this->firstName = (string) $user->first_name;
        $this->lastName = (string) $user->last_name;
        $this->address = (string) $user->address;
        $this->postalCode = (string) $user->postal_code;
        $this->city = (string) $user->city;
        $this->country = array_key_exists((string) $user->country, $this->countries()) ? (string) $user->country : 'FR';

        $this->editingAddress = !$this->addressIsComplete();
    }

    public function rendering(View $view): void
    {
        $view->title('Mon panier');
    }

    /**
     * @return Collection<int, CartGroup>
     */
    #[Computed]
    public function groups(): Collection
    {
        return app(Cart::class)->groups(auth()->user(), app(OrderPricing::class));
    }

    /**
     * Commande du récapitulatif : celle choisie, sinon la première qui peut être payée.
     */
    #[Computed]
    public function selected(): ?CartGroup
    {
        return $this->groups->get($this->sellerId) ?? ($this->groups->first(fn(CartGroup $group) => $group->canPay()) ?? $this->groups->first());
    }

    public function select(int $sellerId): void
    {
        $this->sellerId = $sellerId;
        unset($this->selected);
    }

    public function remove(int $listingId): void
    {
        app(Cart::class)->remove($listingId);
        unset($this->groups, $this->selected);
    }

    public function editAddress(): void
    {
        $this->editingAddress = true;
    }

    public function saveAddress(): void
    {
        $this->validate();
        $this->editingAddress = false;
    }

    /**
     * Payer la commande du récapitulatif : réservation des cartes puis page de paiement Stripe.
     * Le navigateur n'envoie que le choix du vendeur : les cartes, leurs prix et les frais sont relus en base.
     */
    public function pay(StartCheckout $start): void
    {
        $this->validate();
        $this->editingAddress = false;

        $group = $this->selected;

        if ($group === null || !$group->canPay()) {
            $this->addError('cart', 'Cette commande ne peut pas être payée. Vérifiez les cartes de votre panier.');

            return;
        }

        try {
            $checkout = $start->handle(auth()->user(), $group->buyable->modelKeys(), [
                'first_name' => $this->firstName,
                'last_name' => $this->lastName,
                'address' => $this->address,
                'postal_code' => $this->postalCode,
                'city' => $this->city,
                'country' => $this->country,
            ]);
        } catch (ApiErrorException | RuntimeException) {
            // Stripe injoignable (ou clé absente) : les cartes ont déjà été libérées par StartCheckout
            $this->addError('cart', 'Le paiement est momentanément indisponible. Réessayez dans quelques minutes.');

            return;
        } finally {
            // Le panier a pu changer (cartes réservées ou refusées) : il est relu au prochain affichage
            unset($this->groups, $this->selected);
        }

        $this->redirect($checkout->stripe_checkout_url);
    }

    /**
     * @return array<string, mixed>
     */
    protected function rules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:100'],
            'lastName' => ['required', 'string', 'max:100'],
            'address' => ['required', 'string', 'max:255'],
            'postalCode' => ['required', 'string', 'max:10', 'regex:/^[A-Za-z0-9 -]+$/'],
            'city' => ['required', 'string', 'max:100'],
            'country' => ['required', 'in:' . implode(',', array_keys($this->countries()))],
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'firstName' => 'prénom',
            'lastName' => 'nom',
            'address' => 'adresse',
            'postalCode' => 'code postal',
            'city' => 'ville',
            'country' => 'pays',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function countries(): array
    {
        return config('marketplace.checkout.shipping_countries');
    }

    private function addressIsComplete(): bool
    {
        return collect([$this->firstName, $this->lastName, $this->address, $this->postalCode, $this->city])->every(fn(string $value) => trim($value) !== '');
    }
}; ?>

@php
  $groups = $this->groups;
  $selected = $this->selected;
  $cardCount = $groups->sum(fn($group) => $group->listings->count());
@endphp

<div class="max-w-page mx-auto w-full px-4 pb-16 sm:px-6">
  <header class="pb-6 pt-6 md:pb-8 md:pt-12">
    <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">
      Mon panier
      @if ($cardCount > 0)
        ({{ trans_choice(':count carte|:count cartes', $cardCount) }} ·
        {{ trans_choice(':count vendeur|:count vendeurs', $groups->count()) }})
      @endif
    </h1>
    @if ($cardCount > 0)
      <p class="mt-2 text-sm text-zinc-500">
        Les cartes d'un même vendeur sont regroupées en une seule commande : un seul port à payer.
      </p>
    @endif
  </header>

  @if (session('status'))
    <p class="mb-6 rounded-lg border border-zinc-200 bg-zinc-50 px-4 py-3 text-sm text-zinc-700" role="status">
      {{ session('status') }}
    </p>
  @endif

  @error('cart')
    <p class="mb-6 rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert">
      {{ $message }}
    </p>
  @enderror

  @if ($groups->isEmpty())
    <div class="rounded-lg border border-zinc-200 bg-zinc-50 px-6 py-12 text-center">
      <p class="text-sm text-zinc-500">Votre panier est vide.</p>
      <flux:button class="mt-4" variant="primary" :href="route('search')" wire:navigate>Trouver des cartes
      </flux:button>
    </div>
  @else
    <div class="grid items-start gap-6 lg:grid-cols-[1fr_400px] lg:gap-8">
      {{-- Une commande par vendeur --}}
      <div class="flex flex-col gap-6">
        @foreach ($groups as $sellerId => $group)
          @php
            $isSelected = $selected?->seller->is($group->seller);
          @endphp
          {{-- Avec plusieurs vendeurs, la commande du récapitulatif est mise en évidence --}}
          @php
            $highlighted = $isSelected && $groups->count() > 1;
          @endphp
          <section wire:key="group-{{ $sellerId }}" aria-labelledby="group-title-{{ $sellerId }}"
            @class([
                'rounded-lg border bg-white px-4 py-5 sm:px-6 sm:py-6',
                'border-zinc-200' => !$highlighted,
                'border-brand ring-brand/20 ring-1' => $highlighted,
            ])>
            <div class="flex flex-wrap items-baseline justify-between gap-2">
              <h2 id="group-title-{{ $sellerId }}" class="font-sans text-base font-semibold text-zinc-900">
                Commande — {{ $group->seller->username }}
                <span class="text-[13px] font-normal text-zinc-500">
                  ·
                  @if ($group->listings->count() > 1)
                    {{ $group->listings->count() }} cartes, un seul envoi
                  @elseif ($groups->count() > 1)
                    commande séparée
                  @else
                    1 carte
                  @endif
                </span>
              </h2>
              @if (!$isSelected && $group->canPay())
                <flux:button size="sm" wire:click="select({{ $sellerId }})">Voir le récapitulatif</flux:button>
              @endif
            </div>

            <ul class="mt-4 flex flex-col gap-4">
              @foreach ($group->listings as $listing)
                @php
                  $photo = $listing->photos->first();
                  $buyable = $group->buyable->contains($listing);
                @endphp
                <li wire:key="listing-{{ $listing->id }}" class="flex items-center gap-4">
                  <div class="h-[88px] w-16 shrink-0 overflow-hidden rounded bg-zinc-100">
                    @if ($photo)
                      <img src="{{ $photo->thumbnailUrl() }}" alt="" class="size-full object-cover">
                    @elseif ($listing->card->image)
                      <img src="{{ $listing->card->imageUrl('low') }}" alt=""
                        class="size-full object-contain p-1">
                    @endif
                  </div>

                  <div class="min-w-0 flex-1">
                    <a href="{{ $listing->url() }}"
                      class="hover:text-brand block truncate text-[15px] font-semibold text-zinc-900" wire:navigate>
                      {{ $listing->card->title() }}
                    </a>
                    <p class="mt-1 text-[13px] text-zinc-500">
                      {{ $listing->conditionLabel() }} · {{ $listing->edition->label() }} ·
                      {{ $listing->language->shortLabel() }}
                    </p>
                    @if (!$buyable && !$group->pendingCheckout)
                      <p class="mt-1 text-[13px] font-medium text-red-700">
                        {{ $listing->seller_id === auth()->id() ? 'C\'est votre annonce' : 'Plus disponible' }}
                      </p>
                    @endif
                  </div>

                  <p @class([
                      'font-display shrink-0 text-lg font-bold',
                      'text-brand' => $buyable,
                      'text-zinc-400 line-through' => !$buyable && !$group->pendingCheckout,
                      'text-zinc-900' => $group->pendingCheckout,
                  ])>
                    {{ $listing->formattedPrice() }}
                  </p>

                  @unless ($group->pendingCheckout)
                    <button type="button" wire:click="remove({{ $listing->id }})"
                      class="hover:text-brand shrink-0 text-[13px] text-zinc-500"
                      aria-label="Retirer {{ $listing->card->title() }} du panier">
                      Retirer
                    </button>
                  @endunless
                </li>
              @endforeach
            </ul>

            @if ($group->pendingCheckout)
              <div class="mt-5 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
                <p>
                  Un paiement est en cours pour cette commande. Vos cartes sont réservées jusqu'à
                  {{ $group->pendingCheckout->expires_at->timezone('Europe/Paris')->format('H\hi') }}.
                </p>
                <div class="mt-3 flex flex-wrap gap-3">
                  <flux:button size="sm" variant="primary" :href="$group->pendingCheckout->stripe_checkout_url">
                    Reprendre le paiement
                  </flux:button>
                  <flux:button size="sm" :href="route('checkout.cancel', $group->pendingCheckout)">
                    Annuler le paiement
                  </flux:button>
                </div>
              </div>
            @endif
          </section>
        @endforeach
      </div>

      {{-- Récapitulatif de la commande choisie --}}
      @if ($selected?->quote && $selected->canPay())
        @php
          $quote = $selected->quote;
        @endphp
        <aside aria-labelledby="summary-title"
          class="rounded-lg border border-zinc-200 bg-white px-4 py-5 sm:px-6 sm:py-6 lg:sticky lg:top-6">
          <h2 id="summary-title" class="font-sans text-base font-semibold text-zinc-900">
            Récapitulatif — commande {{ $selected->seller->username }}
          </h2>

          <dl class="mt-4 flex flex-col gap-3 text-sm text-zinc-900">
            <div class="flex justify-between gap-4">
              <dt>Sous-total ({{ trans_choice(':count carte|:count cartes', $selected->buyable->count()) }})</dt>
              <dd>{{ Money::format($quote->subtotal) }}</dd>
            </div>
            <div class="flex justify-between gap-4">
              <dt>Port — {{ Str::lower($quote->shippingMethod->label()) }}</dt>
              <dd>{{ Money::format($quote->shippingFee) }}</dd>
            </div>
            <div class="flex justify-between gap-4">
              <dt>Protection acheteur</dt>
              <dd>{{ Money::format($quote->protectionFee) }}</dd>
            </div>
            <div class="flex justify-between gap-4 border-t border-zinc-200 pt-4 font-semibold">
              <dt>Total</dt>
              <dd class="text-brand">{{ Money::format($quote->total()) }}</dd>
            </div>
          </dl>

          <form wire:submit="pay" class="mt-5">
            <h3 class="font-sans text-sm font-semibold text-zinc-900">Adresse de livraison</h3>

            @if ($editingAddress)
              <div class="mt-3 grid grid-cols-2 gap-3">
                <flux:input wire:model="firstName" label="Prénom" autocomplete="shipping given-name" required />
                <flux:input wire:model="lastName" label="Nom" autocomplete="shipping family-name" required />
                <div class="col-span-2">
                  <flux:input wire:model="address" label="Adresse" autocomplete="shipping street-address" required />
                </div>
                <flux:input wire:model="postalCode" label="Code postal" autocomplete="shipping postal-code" required />
                <flux:input wire:model="city" label="Ville" autocomplete="shipping address-level2" required />
                <div class="col-span-2">
                  <flux:select wire:model="country" label="Pays" autocomplete="shipping country">
                    @foreach ($this->countries() as $code => $name)
                      <flux:select.option value="{{ $code }}">{{ $name }}</flux:select.option>
                    @endforeach
                  </flux:select>
                </div>
              </div>
              <flux:button class="mt-3" size="sm" wire:click="saveAddress">Valider l'adresse</flux:button>
            @else
              <address class="mt-2 text-[13px] not-italic leading-5 text-zinc-500">
                {{ $firstName }} {{ $lastName }}<br>
                {{ $address }}<br>
                {{ $postalCode }} {{ $city }}, {{ $this->countries()[$country] ?? $country }}
              </address>
              <button type="button" wire:click="editAddress"
                class="hover:text-brand mt-3 text-sm font-semibold text-zinc-900">
                Modifier
              </button>
            @endif

            <flux:button type="submit" variant="primary" class="mt-5 w-full">
              Payer {{ Money::format($quote->total()) }}
            </flux:button>
          </form>

          <p class="mt-4 text-xs text-zinc-500">
            Paiement sécurisé par Stripe. Vos cartes sont réservées
            {{ config('marketplace.checkout.reservation_minutes') }} minutes pendant le paiement.
          </p>
        </aside>
      @endif
    </div>
  @endif
</div>
