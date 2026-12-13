<?php

use App\Actions\Orders\ConfirmReception;
use App\Actions\Orders\RefundOrder;
use App\Actions\Orders\ShipOrder;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Stripe\Exception\ApiErrorException;

/*
 * Détail d'une commande (tâche n° 23, maquette Figma 06) : suivi en 4 étapes, cartes et montants figés,
 * historique tracé, et les actions permises à l'utilisateur connecté :
 * - vendeur : expédier avec un numéro de suivi (RG-21), annuler avant l'expédition (RG-22) ;
 * - acheteur : confirmer la réception (RG-23, le vendeur est payé : RG-24), ouvrir un litige (RG-25, tâche n° 33).
 * Chaque action repasse par l'OrderPolicy, puis par une Action métier et la machine à états de la commande.
 */
new #[Layout('components.layouts.public')] class extends Component {
    #[Locked]
    public Order $order;

    public string $trackingNumber = '';

    public ?string $notice = null;

    public bool $noticeIsError = false;

    public function mount(Order $order): void
    {
        Gate::authorize('view', $order);

        $this->order = $order;
    }

    public function rendering(View $view): void
    {
        $view->title('Commande n° ' . $this->order->id);
    }

    public function ship(ShipOrder $ship): void
    {
        $this->authorize('ship', $this->order);

        $validated = $this->validate(['trackingNumber' => ['required', 'string', 'min:6', 'max:40', 'regex:/^[A-Za-z0-9 -]+$/']], ['trackingNumber.regex' => 'Le numéro de suivi ne contient que des lettres, des chiffres, des espaces et des tirets.'], ['trackingNumber' => 'numéro de suivi']);

        $this->run(fn() => $ship->handle($this->order, auth()->user(), strtoupper(trim($validated['trackingNumber']))), 'Commande expédiée : l\'acheteur est prévenu.');
    }

    public function confirmReception(ConfirmReception $confirm): void
    {
        $this->authorize('confirmReception', $this->order);

        $this->run(fn() => $confirm->handle($this->order, auth()->user()), 'Réception confirmée : le vendeur est payé. Merci !');
    }

    public function cancel(RefundOrder $refund): void
    {
        $this->authorize('cancel', $this->order);

        $this->run(fn() => $refund->handle($this->order, auth()->user(), 'vente annulée par le vendeur'), 'Vente annulée : l\'acheteur est intégralement remboursé.');
    }

    /**
     * Exécute l'action et traduit ses échecs en message : la commande a changé de statut entre-temps
     * (machine à états), ou Stripe n'a pas répondu (rien n'a changé, on peut réessayer).
     */
    private function run(Closure $action, string $success): void
    {
        try {
            $done = $action();
            [$this->notice, $this->noticeIsError] = $done === false ? ['Cette commande a changé de statut entre-temps : action annulée.', true] : [$success, false];
            $this->reset('trackingNumber');
        } catch (InvalidOrderTransition) {
            [$this->notice, $this->noticeIsError] = ['Cette commande a changé de statut entre-temps : action annulée.', true];
        } catch (ApiErrorException $e) {
            report($e);
            [$this->notice, $this->noticeIsError] = ['Le service de paiement ne répond pas : rien n\'a été modifié, réessayez dans un instant.', true];
        }

        $this->order->refresh();
    }

    public function with(): array
    {
        $order = $this->order->load(['buyer', 'listings.card.set', 'listings.seller', 'listings.photos' => fn(HasMany $photos) => $photos->where('position', 1), 'history.user', 'dispute']);
        $user = auth()->user();
        $seller = $order->seller();

        return [
            'isBuyer' => $order->buyer_id === $user->id,
            'isSeller' => $seller?->id === $user->id,
            'seller' => $seller,
            'steps' => $this->steps($order),
        ];
    }

    /**
     * Les 4 étapes du suivi (maquette) : faite, avec sa date et un détail.
     *
     * @return list<array{label: string, done: bool, detail: string}>
     */
    private function steps(Order $order): array
    {
        $date = fn($at) => $at?->timezone('Europe/Paris')->format('d/m/Y');
        $completed = $order->status === OrderStatus::Completed;

        return [['label' => 'Payée', 'done' => true, 'detail' => $date($order->paid_at)], ['label' => 'Expédiée', 'done' => $order->shipped_at !== null, 'detail' => $order->shipped_at ? $date($order->shipped_at) . ' · suivi ' . $order->tracking_number : 'avant le ' . $date($order->shippingDeadline())], ['label' => 'Reçue', 'done' => $order->received_at !== null, 'detail' => $order->received_at ? $date($order->received_at) : 'en attente'], ['label' => 'Terminée', 'done' => $completed, 'detail' => $completed ? 'fonds versés au vendeur' : 'fonds bloqués']];
    }
}; ?>

@php
  $status = $order->status;
  $date = fn($at) => $at?->timezone('Europe/Paris')->format('d/m/Y');
  $other = $isBuyer ? $seller : $order->buyer;
@endphp

<div class="max-w-page mx-auto w-full px-4 pb-16 pt-8 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="text-xs text-zinc-500">
    @if ($isBuyer)
      <a href="{{ route('orders.purchases') }}" class="hover:text-brand" wire:navigate>Mes achats</a>
    @elseif ($isSeller)
      <a href="{{ route('orders.sales') }}" class="hover:text-brand" wire:navigate>Mes ventes</a>
    @else
      Commandes
    @endif
    / Commande n° {{ $order->id }}
  </nav>

  <div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="font-display text-2xl font-bold text-zinc-900 sm:text-[32px]">
      Commande n° {{ $order->id }}@if ($other)
        — {{ $other->username }}
      @endif
    </h1>
    <flux:badge :color="$status->color()" size="sm">{{ $status->label() }}</flux:badge>
  </div>

  {{-- Suivi en 4 étapes --}}
  <ol class="mt-8 grid grid-cols-4 gap-2" aria-label="Étapes de la commande">
    @foreach ($steps as $i => $step)
      <li @class([
          'flex flex-col gap-1',
          'items-start text-left' => $i === 0,
          'items-center text-center' => $i > 0 && $i < 3,
          'items-end text-right' => $i === 3,
      ])>
        <span @class([
            'size-5 rounded-full border-2',
            'border-brand bg-brand' => $step['done'],
            'border-brand bg-white' => !$step['done'],
        ]) aria-hidden="true"></span>
        <span class="text-sm font-semibold text-zinc-900">
          {{ $step['label'] }}<span class="sr-only"> : {{ $step['done'] ? 'fait' : 'à venir' }}</span>
        </span>
        <span class="hidden text-xs text-zinc-500 sm:block">{{ $step['detail'] }}</span>
      </li>
    @endforeach
  </ol>

  @if ($notice)
    <div class="mt-6" role="status">
      <flux:callout :variant="$noticeIsError ? 'danger' : 'success'"
        :icon="$noticeIsError ? 'exclamation-triangle' : 'check-circle'" :heading="$notice" />
    </div>
  @endif

  {{-- Ce qui va se passer ensuite, selon le statut et le rôle --}}
  <div class="bg-brand-soft border-brand-muted mt-6 rounded-lg border px-5 py-4 text-sm">
    @switch($status)
      @case(OrderStatus::Paid)
        <p class="font-semibold text-zinc-900">
          @if ($isSeller)
            Expédiez la commande avant le {{ $date($order->shippingDeadline()) }} et saisissez le numéro de suivi.
          @else
            Le vendeur a jusqu'au {{ $date($order->shippingDeadline()) }} pour expédier votre commande.
          @endif
        </p>
        <p class="mt-1 text-zinc-600">Passé ce délai, la commande est annulée et l'acheteur intégralement remboursé.</p>
      @break

      @case(OrderStatus::Shipped)
        <p class="font-semibold text-zinc-900">
          Sans action de l'acheteur, la réception sera confirmée automatiquement le
          {{ $date($order->autoConfirmDate()) }}.
        </p>
        <p class="mt-1 text-zinc-600">Un problème avec le colis ? L'acheteur peut ouvrir un litige avant cette date : les
          fonds restent bloqués.</p>
      @break

      @case(OrderStatus::Disputed)
        <p class="font-semibold text-zinc-900">Un litige est en cours : les fonds restent bloqués.</p>
        <p class="mt-1 text-zinc-600">Un modérateur va trancher : remboursement de l'acheteur ou versement au vendeur.</p>
      @break

      @case(OrderStatus::Completed)
        <p class="font-semibold text-zinc-900">Commande terminée le {{ $date($order->closed_at) }}.</p>
        <p class="mt-1 text-zinc-600">{{ Money::format($order->sellerPayout()) }} ont été versés au vendeur.</p>
      @break

      @case(OrderStatus::Refunded)
        <p class="font-semibold text-zinc-900">Commande annulée et remboursée le {{ $date($order->closed_at) }}.</p>
        <p class="mt-1 text-zinc-600">{{ Money::format($order->total) }} ont été remboursés à l'acheteur, frais de
          protection compris.</p>
      @break

    @endswitch
  </div>

  <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_380px]">
    {{-- Cartes et montants figés à l'achat (RG-16) --}}
    <section class="rounded-lg border border-zinc-200 bg-white p-5">
      <h2 class="text-base font-semibold text-zinc-900">Cartes de la commande</h2>
      <ul class="mt-4 divide-y divide-zinc-100">
        @foreach ($order->listings as $listing)
          <li class="flex items-center gap-4 py-3">
            <div class="h-16 w-12 shrink-0 overflow-hidden rounded bg-zinc-100">
              @if ($photo = $listing->photos->first())
                <img src="{{ $photo->thumbnailUrl() }}" alt="" class="size-full object-cover">
              @endif
            </div>
            <div class="min-w-0 flex-1">
              <p class="truncate text-sm font-semibold text-zinc-900">{{ $listing->card->title() }}</p>
              <p class="text-xs text-zinc-500">{{ $listing->conditionLabel() }} · {{ $listing->edition->label() }} ·
                {{ $listing->language->shortLabel() }}</p>
            </div>
            <p class="text-sm font-semibold text-zinc-900">{{ $listing->formattedPrice() }}</p>
          </li>
        @endforeach
      </ul>

      <dl class="mt-2 space-y-1 border-t border-zinc-200 pt-4 text-sm">
        <div class="flex justify-between">
          <dt class="text-zinc-500">Cartes</dt>
          <dd>{{ Money::format($order->subtotal) }}</dd>
        </div>
        <div class="flex justify-between">
          <dt class="text-zinc-500">Frais de port</dt>
          <dd>{{ Money::format($order->shipping_fee) }}</dd>
        </div>
        @if ($isSeller)
          <div class="flex justify-between font-semibold">
            <dt>Vous recevez (cartes + port)</dt>
            <dd>{{ Money::format($order->sellerPayout()) }}</dd>
          </div>
        @else
          <div class="flex justify-between">
            <dt class="text-zinc-500">Protection acheteur</dt>
            <dd>{{ Money::format($order->protection_fee) }}</dd>
          </div>
          <div class="flex justify-between font-semibold">
            <dt>Total payé</dt>
            <dd>{{ Money::format($order->total) }}</dd>
          </div>
        @endif
      </dl>
    </section>

    <aside class="flex flex-col gap-6">
      <section class="rounded-lg border border-zinc-200 bg-white p-5">
        <h2 class="text-base font-semibold text-zinc-900">Que voulez-vous faire ?</h2>

        <div class="mt-4 flex flex-col gap-3">
          @can('ship', $order)
            <form wire:submit="ship" class="flex flex-col gap-3">
              <flux:input wire:model="trackingNumber" label="Numéro de suivi" placeholder="6A123456789" autocomplete="off"
                required />
              <flux:button type="submit" variant="primary" class="w-full">Marquer comme expédiée</flux:button>
            </form>
          @endcan

          @can('cancel', $order)
            <flux:button wire:click="cancel" wire:confirm="Annuler la vente ? L'acheteur sera intégralement remboursé."
              class="w-full">
              Annuler la vente
            </flux:button>
          @endcan

          @can('confirmReception', $order)
            <flux:button variant="primary" wire:click="confirmReception"
              wire:confirm="Confirmer la réception ? Le vendeur sera payé : vous ne pourrez plus ouvrir de litige."
              class="w-full">J'ai bien reçu mes cartes</flux:button>
          @endcan

          @if (Route::has('disputes.create'))
            @can('create', [App\Models\Dispute::class, $order])
              <flux:button :href="route('disputes.create', $order)" class="w-full" wire:navigate>
                Signaler un problème (ouvrir un litige)
              </flux:button>
            @endcan
          @endif

          @if ($order->dispute && Route::has('disputes.show'))
            <flux:button :href="route('disputes.show', $order->dispute)" class="w-full" wire:navigate>
              Voir le litige
            </flux:button>
          @endif

          @if ($isBuyer && $seller && Route::has('conversations.start'))
            <flux:button :href="route('conversations.start', $order->listings->first())" class="w-full" wire:navigate>
              Contacter le vendeur</flux:button>
          @endif

          @if ($isBuyer || $isSeller)
            <a href="{{ route('contact', ['commande' => $order->id]) }}" class="text-brand text-sm hover:underline"
              wire:navigate>Contacter le SAV à propos de cette commande</a>
          @endif

          @if ($isBuyer)
            <p class="text-sm font-semibold text-zinc-900">Total payé : {{ Money::format($order->total) }}</p>
          @elseif ($isSeller)
            <p class="text-sm font-semibold text-zinc-900">Vous recevez : {{ Money::format($order->sellerPayout()) }}
            </p>
          @endif
        </div>
      </section>

      {{-- Adresse de livraison recopiée à l'achat : utile au vendeur pour expédier --}}
      <section class="rounded-lg border border-zinc-200 bg-white p-5 text-sm">
        <h2 class="text-base font-semibold text-zinc-900">Livraison</h2>
        <address class="mt-3 not-italic text-zinc-700">
          {{ $order->shipping_first_name }} {{ $order->shipping_last_name }}<br>
          {{ $order->shipping_address }}<br>
          {{ $order->shipping_postal_code }} {{ $order->shipping_city }}<br>
          {{ config('marketplace.checkout.shipping_countries.' . $order->shipping_country, $order->shipping_country) }}
        </address>
        @if ($order->tracking_number)
          <p class="mt-3">Suivi : <span class="font-semibold">{{ $order->tracking_number }}</span></p>
        @endif
      </section>
    </aside>
  </div>

  {{-- Notation du vendeur, une fois la commande terminée (tâche n° 29) --}}
  @if ($status === OrderStatus::Completed)
    <div class="mt-6">
      <livewire:orders.review :order="$order" :key="'review-' . $order->id" />
    </div>
  @endif

  {{-- Historique : chaque transition tracée, avec sa date et son auteur --}}
  <section class="mt-6 rounded-lg border border-zinc-200 bg-white p-5">
    <h2 class="text-base font-semibold text-zinc-900">Historique</h2>
    <ol class="mt-4 space-y-3 text-sm">
      @foreach ($order->history as $change)
        <li class="flex flex-wrap gap-x-3">
          <time class="text-zinc-500" datetime="{{ $change->created_at->toIso8601String() }}">
            {{ $change->created_at->timezone('Europe/Paris')->format('d/m/Y H\hi') }}
          </time>
          <span class="font-semibold text-zinc-900">{{ $change->to_status->label() }}</span>
          <span class="text-zinc-500">
            {{ $change->user?->username ?? 'automatique' }}@if ($change->note)
              · {{ $change->note }}
            @endif
          </span>
        </li>
      @endforeach
    </ol>
  </section>
</div>
