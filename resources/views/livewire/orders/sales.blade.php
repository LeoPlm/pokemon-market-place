<?php

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * « Mes ventes » (tâche n° 23, US-18) : les commandes du vendeur connecté et son solde :
 * - en attente : ventes en cours, fonds conservés par la plateforme (séquestre) ;
 * - versé : ventes terminées, transférées sur son compte Stripe (RG-24).
 */
new class extends Component {
    use WithPagination;

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    #[Computed]
    public function orders(): LengthAwarePaginator
    {
        return Order::query()
            ->soldBy(auth()->user())
            ->with(['buyer', 'listings.card.set', 'listings.seller'])
            ->latest('paid_at')
            ->latest('id')
            ->paginate(10);
    }

    /**
     * Solde : somme des montants versés ou à verser (RG-17 : cartes + port, lus dans les montants figés).
     *
     * @return array{pending: int, paid: int, toShip: int}
     */
    #[Computed]
    public function balance(): array
    {
        $sum = fn(array $statuses) => (int) Order::query()->soldBy(auth()->user())->whereIn('status', $statuses)->sum(DB::raw('subtotal + shipping_fee'));

        return [
            'pending' => $sum(OrderStatus::open()),
            'paid' => $sum([OrderStatus::Completed]),
            'toShip' => Order::query()->soldBy(auth()->user())->where('status', OrderStatus::Paid)->count(),
        ];
    }
}; ?>

<section class="w-full space-y-6">
  <div>
    <flux:heading size="xl" level="1">Mes ventes</flux:heading>
    <flux:subheading>Expédiez sous 5 jours ; vous êtes payé dès que l'acheteur confirme la réception.</flux:subheading>
  </div>

  <div class="grid gap-4 sm:grid-cols-3">
    <div class="rounded-lg border border-zinc-200 p-4">
      <p class="text-sm text-zinc-500">À expédier</p>
      <p class="font-display mt-1 text-2xl font-bold">{{ $this->balance['toShip'] }}</p>
    </div>
    <div class="rounded-lg border border-zinc-200 p-4">
      <p class="text-sm text-zinc-500">En attente (séquestre)</p>
      <p class="font-display mt-1 text-2xl font-bold">{{ Money::format($this->balance['pending']) }}</p>
    </div>
    <div class="rounded-lg border border-zinc-200 p-4">
      <p class="text-sm text-zinc-500">Déjà versé</p>
      <p class="font-display text-brand mt-1 text-2xl font-bold">{{ Money::format($this->balance['paid']) }}</p>
    </div>
  </div>

  @if ($this->orders->isEmpty())
    <div class="rounded-lg border border-dashed border-zinc-300 px-6 py-12 text-center">
      <p class="text-sm text-zinc-500">Aucune vente pour le moment.</p>
    </div>
  @else
    @include('livewire.orders.partials.table', [
        'orders' => $this->orders,
        'amount' => fn($order) => Money::format($order->sellerPayout()),
        'counterpart' => fn($order) => $order->buyer->username,
        'counterpartLabel' => 'Acheteur',
        'amountLabel' => 'Vous recevez',
    ])
  @endif
</section>
