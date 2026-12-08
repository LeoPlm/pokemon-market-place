<?php

use App\Enums\CheckoutStatus;
use App\Models\Checkout;
use App\Services\Cart;
use App\Support\Money;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Suivi d'un paiement (tâche n° 21) : la page où Stripe renvoie l'acheteur après le paiement (success_url).
 * Arriver ici ne prouve pas que le paiement a réussi (n'importe qui peut ouvrir l'adresse) : seul le webhook
 * Stripe le valide (RG-20, tâche n° 22). La page affiche donc le statut en base et le relit toutes les 3 secondes
 * tant que le paiement est en attente.
 */
new #[Layout('components.layouts.public')] class extends Component {
    #[Locked]
    public Checkout $checkout;

    public function mount(Checkout $checkout): void
    {
        Gate::authorize('view', $checkout);

        $this->checkout = $checkout;
        $this->forgetPaidListings();
    }

    public function rendering(View $view): void
    {
        $view->title('Suivi du paiement');
    }

    /**
     * Relu par wire:poll tant que le webhook n'est pas arrivé.
     */
    public function refreshStatus(): void
    {
        $this->checkout->refresh();
        $this->forgetPaidListings();
    }

    /**
     * Une fois payées, les cartes quittent le panier. Avant, elles y restent : si l'acheteur annule,
     * il retrouve son panier intact.
     */
    private function forgetPaidListings(): void
    {
        if ($this->checkout->status === CheckoutStatus::Paid) {
            // Payé : les annonces appartiennent désormais à la commande (le webhook a vidé checkout_id)
            app(Cart::class)->remove($this->checkout->order?->listings()->pluck('id') ?? []);
        }
    }
}; ?>

@php
  $status = $checkout->status;
@endphp

<div class="mx-auto w-full max-w-2xl px-4 pb-16 pt-10 sm:px-6 md:pt-16"
  @if ($status === CheckoutStatus::Pending) wire:poll.3s="refreshStatus" @endif>
  <section class="rounded-lg border border-zinc-200 bg-white px-6 py-8 text-center" aria-live="polite">
    @switch($status)
      @case(CheckoutStatus::Paid)
        <h1 class="text-2xl font-bold text-zinc-900">Commande confirmée</h1>
        <p class="mt-3 text-sm text-zinc-500">
          Votre paiement de {{ Money::format($checkout->total) }} est validé. Le vendeur a 5 jours pour expédier
          votre commande ; votre argent reste bloqué par la plateforme jusqu'à ce que vous confirmiez la réception.
        </p>
        {{-- L'email de confirmation sera envoyé par le webhook qui crée la commande (tâche n° 22) --}}
        @if ($checkout->order_id && Route::has('orders.show'))
          <flux:button class="mt-6" variant="primary" :href="route('orders.show', $checkout->order_id)" wire:navigate>
            Suivre ma commande
          </flux:button>
        @endif
      @break

      @case(CheckoutStatus::Pending)
        <h1 class="text-2xl font-bold text-zinc-900">Paiement en cours de validation</h1>
        <p class="mt-3 text-sm text-zinc-500">
          Nous attendons la confirmation de Stripe pour votre paiement de {{ Money::format($checkout->total) }}.
          Cette page se met à jour toute seule, cela ne prend en général que quelques secondes.
        </p>
        <p class="mt-2 text-xs text-zinc-500">
          Vous n'avez pas payé ? Vos cartes restent réservées jusqu'à
          {{ $checkout->expires_at->timezone('Europe/Paris')->format('H\hi') }}.
        </p>
        <div class="mt-6 flex flex-wrap justify-center gap-3">
          @if ($checkout->stripe_checkout_url)
            <flux:button variant="primary" :href="$checkout->stripe_checkout_url">Reprendre le paiement</flux:button>
          @endif
          <flux:button :href="route('checkout.cancel', $checkout)">Annuler le paiement</flux:button>
        </div>
      @break

      @default
        <h1 class="text-2xl font-bold text-zinc-900">Paiement non abouti</h1>
        <p class="mt-3 text-sm text-zinc-500">
          Ce paiement a été annulé ou a expiré : vous n'avez pas été débité et les cartes ont été remises en vente.
        </p>
        <flux:button class="mt-6" variant="primary" :href="route('cart')" wire:navigate>Retour au panier</flux:button>
    @endswitch
  </section>
</div>
