<?php

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Litiges ouverts (RG-26), utilisé par le tableau de bord et la page Litiges du back-office (maquette 08).
 * La décision se prend sur la page du litige : elle demande une justification et l'examen des pièces.
 */
new class extends Component {
    #[Locked]
    public ?int $limit = null;

    /**
     * @return Collection<int, Dispute>
     */
    #[Computed]
    public function disputes(): Collection
    {
        return Dispute::query()
            ->where('status', DisputeStatus::Open)
            ->with(['order.buyer', 'order.listings.seller'])
            ->oldest()
            ->when($this->limit, fn($q) => $q->limit($this->limit))
            ->get();
    }
}; ?>

<div class="space-y-3">
  @forelse ($this->disputes as $dispute)
    <div wire:key="dispute-{{ $dispute->id }}"
      class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-5 sm:flex-row sm:items-center">
      <div class="min-w-0 flex-1">
        <p class="font-semibold">Commande n° {{ $dispute->order_id }} — vendeur
          {{ $dispute->order->seller()?->username }}, acheteur {{ $dispute->order->buyer->username }} ·
          {{ Money::format($dispute->order->total) }}</p>
        <p class="text-sm text-zinc-500">Motif : {{ mb_strtolower($dispute->reason->label()) }} · ouvert le
          {{ $dispute->created_at->timezone('Europe/Paris')->format('d/m') }} · fonds gelés</p>
      </div>
      <flux:button variant="primary" :href="route('disputes.show', $dispute)" wire:navigate>Examiner et trancher
      </flux:button>
    </div>
  @empty
    <p class="rounded-lg border border-dashed border-zinc-300 px-6 py-8 text-center text-sm text-zinc-500">
      Aucun litige ouvert.
    </p>
  @endforelse
</div>
