<?php

use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Message;
use App\Models\Order;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;

/*
 * Tableau de bord du membre (tâche n° 24, US-06, US-18) : ce qu'il a à faire, ses chiffres et ses dernières commandes.
 * Le détail est dans « Mes achats », « Mes ventes » et la page de chaque commande.
 */
new #[Title('Tableau de bord')] class extends Component {
    /**
     * Actions attendues de l'utilisateur, la plus urgente d'abord. Vide : rien à faire.
     *
     * @return list<array{label: string, url: string, urgent: bool}>
     */
    #[Computed]
    public function todos(): array
    {
        $user = auth()->user();
        $date = fn($at) => $at->timezone('Europe/Paris')->format('d/m');
        $todos = [];

        foreach (Order::query()->soldBy($user)->where('status', OrderStatus::Paid)->oldest('paid_at')->limit(10)->get() as $order) {
            $todos[] = ['label' => "Expédier la commande n° {$order->id} avant le {$date($order->shippingDeadline())}", 'url' => route('orders.show', $order), 'urgent' => true];
        }

        $disputes = Order::query()->where('status', OrderStatus::Disputed)->where(fn(Builder $q) => $q->where('buyer_id', $user->id)->orWhere(fn(Builder $sold) => $sold->soldBy($user)))->with('dispute')->limit(10)->get();
        foreach ($disputes as $order) {
            $todos[] = ['label' => "Suivre le litige de la commande n° {$order->id}", 'url' => $order->dispute ? route('disputes.show', $order->dispute) : route('orders.show', $order), 'urgent' => true];
        }

        foreach ($user->orders()->where('status', OrderStatus::Shipped)->oldest('shipped_at')->limit(10)->get() as $order) {
            $todos[] = ['label' => "Confirmer la réception de la commande n° {$order->id} (automatique le {$date($order->autoConfirmDate())})", 'url' => route('orders.show', $order), 'urgent' => false];
        }

        // RG-28 : encore notables, c'est-à-dire terminées depuis moins de 14 jours et sans avis
        $since = now()->subDays((int) config('marketplace.reviews.window_days'));
        foreach ($user->orders()->where('status', OrderStatus::Completed)->where('closed_at', '>', $since)->doesntHave('review')->limit(10)->get() as $order) {
            $todos[] = ['label' => "Noter le vendeur de la commande n° {$order->id}", 'url' => route('orders.show', $order), 'urgent' => false];
        }

        if (($unread = Message::query()->unreadFor($user)->count()) > 0) {
            $todos[] = ['label' => $unread > 1 ? "Lire vos {$unread} messages non lus" : 'Lire votre message non lu', 'url' => route('messages.index'), 'urgent' => false];
        }

        return $todos;
    }

    /**
     * @return list<array{label: string, value: string, url: string}>
     */
    #[Computed]
    public function figures(): array
    {
        $user = auth()->user();
        $figures = [['label' => 'Achats en cours', 'value' => (string) $user->orders()->whereIn('status', OrderStatus::open())->count(), 'url' => route('orders.purchases')]];

        if ($user->stripe_account_active || $user->listings()->exists()) {
            $pending = Order::query()->soldBy($user)->whereIn('status', OrderStatus::open())->get()->sum(fn(Order $order) => $order->sellerPayout());

            $figures[] = ['label' => 'Annonces en vente', 'value' => (string) $user->listings()->where('status', ListingStatus::Available)->count(), 'url' => route('listings.mine')];
            $figures[] = ['label' => 'En attente (séquestre)', 'value' => Money::format($pending), 'url' => route('orders.sales')];
            $figures[] = ['label' => 'Note moyenne', 'value' => $user->ratingLabel() ? "★ {$user->ratingLabel()} ({$user->ratingCount()} avis)" : 'Pas encore d\'avis', 'url' => route('users.show', $user)];
        }

        return $figures;
    }

    /**
     * Cinq dernières commandes, achats et ventes confondus.
     *
     * @return Collection<int, Order>
     */
    #[Computed]
    public function recentOrders(): Collection
    {
        $user = auth()->user();

        return Order::query()
            ->where(fn(Builder $q) => $q->where('buyer_id', $user->id)->orWhere(fn(Builder $sold) => $sold->soldBy($user)))
            ->with(['listings.card.set', 'listings.seller', 'buyer'])
            ->latest('paid_at')
            ->latest('id')
            ->limit(5)
            ->get();
    }
}; ?>

<section class="w-full space-y-8">
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <flux:heading size="xl" level="1">Bonjour {{ auth()->user()->username }}</flux:heading>
      <flux:subheading>Voici où en sont vos achats et vos ventes.</flux:subheading>
    </div>
    <div class="flex flex-wrap gap-3">
      <flux:button :href="route('search')" wire:navigate>Trouver une carte</flux:button>
      @can('create', App\Models\Listing::class)
        <flux:button variant="primary" :href="route('listings.create')" wire:navigate>Vendre une carte</flux:button>
      @elsecan('become-seller')
        <flux:button variant="primary" :href="route('settings.seller')" wire:navigate>Devenir vendeur</flux:button>
      @endcan
    </div>
  </div>

  @if (session('status'))
    <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
  @endif

  @if (auth()->user()->isSuspended())
    <flux:callout variant="danger" icon="exclamation-triangle" heading="Votre compte est suspendu"
      text="Vous gardez l'accès à vos commandes en cours, mais vous ne pouvez plus publier, acheter, commenter ni écrire." />
  @endif

  <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($this->figures as $figure)
      <a href="{{ $figure['url'] }}" wire:navigate
        class="hover:border-brand rounded-lg border border-zinc-200 p-4 dark:border-zinc-700">
        <p class="text-sm text-zinc-500 dark:text-zinc-400">{{ $figure['label'] }}</p>
        <p class="font-display mt-1 text-2xl font-bold">{{ $figure['value'] }}</p>
      </a>
    @endforeach
  </div>

  <div class="space-y-3">
    <flux:heading size="lg" level="2">À faire</flux:heading>
    @if ($this->todos === [])
      <p class="rounded-lg border border-dashed border-zinc-300 px-6 py-8 text-center text-sm text-zinc-500">Rien à
        faire pour le moment.</p>
    @else
      <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @foreach ($this->todos as $todo)
          <li>
            <a href="{{ $todo['url'] }}" wire:navigate
              class="flex items-center gap-3 px-4 py-3 text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700">
              <span @class([
                  'size-2 shrink-0 rounded-full',
                  'bg-highlight' => $todo['urgent'],
                  'bg-brand' => !$todo['urgent'],
              ]) aria-hidden="true"></span>
              <span class="flex-1">{{ $todo['label'] }}</span>
              <span class="text-zinc-400" aria-hidden="true">→</span>
            </a>
          </li>
        @endforeach
      </ul>
    @endif
  </div>

  @if ($this->recentOrders->isNotEmpty())
    <div class="space-y-3">
      <flux:heading size="lg" level="2">Dernières commandes</flux:heading>
      <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
        @foreach ($this->recentOrders as $order)
          @php($bought = $order->buyer_id === auth()->id())
          <li class="flex flex-wrap items-center gap-x-4 gap-y-1 px-4 py-3 text-sm">
            <a href="{{ route('orders.show', $order) }}" class="text-brand font-semibold hover:underline"
              wire:navigate>{{ $bought ? 'Achat' : 'Vente' }} n° {{ $order->id }}</a>
            <span class="min-w-0 flex-1 truncate">{{ $order->listings->first()?->card->title() }}@if ($order->listings->count() > 1)
                + {{ $order->listings->count() - 1 }}
              @endif
            </span>
            <span class="font-semibold">{{ Money::format($bought ? $order->total : $order->sellerPayout()) }}</span>
            <flux:badge :color="$order->status->color()" size="sm">{{ $order->status->label() }}</flux:badge>
          </li>
        @endforeach
      </ul>
    </div>
  @endif
</section>
