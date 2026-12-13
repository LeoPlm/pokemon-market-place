<?php

use App\Models\Order;
use App\Support\Money;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * « Mes achats » (tâche n° 23, US-06) : les commandes de l'acheteur connecté, et uniquement les siennes.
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
            ->where('buyer_id', auth()->id())
            ->with(['listings.card.set', 'listings.seller'])
            ->latest('paid_at')
            ->latest('id')
            ->paginate(10);
    }
}; ?>

<section class="w-full space-y-6">
  <div>
    <flux:heading size="xl" level="1">Mes achats</flux:heading>
    <flux:subheading>Votre argent reste bloqué par la plateforme jusqu'à ce que vous confirmiez la réception.
    </flux:subheading>
  </div>

  @if ($this->orders->isEmpty())
    <div class="rounded-lg border border-dashed border-zinc-300 px-6 py-12 text-center">
      <p class="text-sm text-zinc-500">Vous n'avez encore rien acheté.</p>
      <flux:button class="mt-4" variant="primary" :href="route('search')" wire:navigate>Trouver une carte
      </flux:button>
    </div>
  @else
    @include('livewire.orders.partials.table', [
        'orders' => $this->orders,
        'amount' => fn($order) => Money::format($order->total),
        'counterpart' => fn($order) => $order->seller()?->username,
        'counterpartLabel' => 'Vendeur',
        'amountLabel' => 'Total payé',
    ])
  @endif
</section>
