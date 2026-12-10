<?php

use App\Enums\OrderStatus;
use App\Enums\ReportStatus;
use App\Models\Order;
use App\Models\Report;
use App\Support\Money;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Back-office : tableau de bord (US-25, maquette Figma 08). Chiffres du mois en cours, hors commandes
 * remboursées : ventes, volume des cartes vendues, frais de protection (la rémunération de la plateforme, RG-14),
 * et les signalements à traiter.
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    public function rendering(View $view): void
    {
        $view->title('Tableau de bord');
    }

    public function with(): array
    {
        $month = Order::query()->where('paid_at', '>=', now()->startOfMonth())->where('status', '!=', OrderStatus::Refunded)->toBase()->selectRaw('count(*) as sales, coalesce(sum(subtotal), 0) as volume, coalesce(sum(protection_fee), 0) as fees')->first();

        return [
            'stats' => [['label' => 'Ventes ce mois-ci', 'value' => (int) $month->sales, 'brand' => false], ['label' => 'Volume vendu', 'value' => Money::format((int) $month->volume), 'brand' => true], ['label' => 'Frais de protection encaissés', 'value' => Money::format((int) $month->fees), 'brand' => true], ['label' => 'Signalements ouverts', 'value' => Report::query()->where('status', ReportStatus::Pending)->count(), 'brand' => false]],
        ];
    }
}; ?>

<div class="space-y-8">
  <h1 class="font-display text-[32px] font-bold">Tableau de bord</h1>

  <dl class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    @foreach ($stats as $stat)
      <div class="rounded-lg border border-zinc-200 p-5">
        <dt class="text-sm text-zinc-500">{{ $stat['label'] }}</dt>
        <dd @class([
            'font-display mt-2 text-[28px] font-bold',
            'text-brand' => $stat['brand'],
        ])>{{ $stat['value'] }}</dd>
      </div>
    @endforeach
  </dl>

  <section class="space-y-3">
    <div class="flex items-center justify-between">
      <h2 class="font-display text-xl font-bold">Signalements à traiter</h2>
      <a href="{{ route('backoffice.reports') }}" class="text-brand text-sm hover:underline" wire:navigate>Tout voir</a>
    </div>
    <livewire:backoffice.reports-table :limit="5" />
  </section>

  @if (view()->exists('livewire.backoffice.disputes-list'))
    <section class="space-y-3">
      <h2 class="font-display text-xl font-bold">Litiges ouverts</h2>
      <livewire:backoffice.disputes-list :limit="3" />
    </section>
  @endif
</div>
