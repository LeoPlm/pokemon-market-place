{{--
  Tableau de commandes commun à « Mes achats » et « Mes ventes ».
  Paramètres : $orders (paginés), $amount et $counterpart (fonctions qui reçoivent la commande),
  $amountLabel et $counterpartLabel (titres des colonnes).
--}}
<div class="overflow-x-auto rounded-lg border border-zinc-200">
  <table class="w-full text-left text-sm">
    <thead class="bg-zinc-50 text-xs uppercase text-zinc-500">
      <tr>
        <th scope="col" class="px-4 py-3">Commande</th>
        <th scope="col" class="px-4 py-3">Cartes</th>
        <th scope="col" class="px-4 py-3">{{ $counterpartLabel }}</th>
        <th scope="col" class="px-4 py-3">{{ $amountLabel }}</th>
        <th scope="col" class="px-4 py-3">Statut</th>
      </tr>
    </thead>
    <tbody class="divide-y divide-zinc-100">
      @foreach ($orders as $order)
        <tr wire:key="order-{{ $order->id }}">
          <td class="whitespace-nowrap px-4 py-3">
            <a href="{{ route('orders.show', $order) }}" class="text-brand font-semibold hover:underline"
              wire:navigate>n° {{ $order->id }}</a>
            <p class="text-xs text-zinc-500">{{ $order->paid_at->timezone('Europe/Paris')->format('d/m/Y') }}</p>
          </td>
          <td class="px-4 py-3">
            {{ $order->listings->first()?->card->title() }}
            @if ($order->listings->count() > 1)
              <span class="text-zinc-500">+ {{ $order->listings->count() - 1 }}</span>
            @endif
          </td>
          <td class="px-4 py-3">{{ $counterpart($order) }}</td>
          <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ $amount($order) }}</td>
          <td class="px-4 py-3">
            <flux:badge :color="$order->status->color()" size="sm">{{ $order->status->label() }}</flux:badge>
          </td>
        </tr>
      @endforeach
    </tbody>
  </table>
</div>

{{ $orders->links() }}
