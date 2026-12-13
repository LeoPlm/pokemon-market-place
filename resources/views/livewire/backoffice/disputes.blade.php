<?php

use App\Enums\DisputeStatus;
use App\Models\Dispute;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Back-office : litiges ouverts, puis les 20 derniers tranchés (décision et modérateur).
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    public function rendering(View $view): void
    {
        $view->title('Litiges');
    }

    /**
     * @return Collection<int, Dispute>
     */
    #[Computed]
    public function resolved(): Collection
    {
        return Dispute::query()->where('status', DisputeStatus::Resolved)->with('moderator')->latest('resolved_at')->limit(20)->get();
    }
}; ?>

<div class="space-y-8">
  <h1 class="font-display text-[32px] font-bold">Litiges</h1>
  <livewire:backoffice.disputes-list />

  <section class="space-y-3">
    <h2 class="font-display text-xl font-bold">Derniers litiges tranchés</h2>
    <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 text-sm">
      @forelse ($this->resolved as $dispute)
        <li class="flex flex-wrap justify-between gap-2 px-4 py-3">
          <a href="{{ route('disputes.show', $dispute) }}" class="text-brand font-semibold hover:underline"
            wire:navigate>Commande n° {{ $dispute->order_id }}</a>
          <span>{{ $dispute->decision->label() }} · {{ $dispute->moderator?->username }} ·
            {{ $dispute->resolved_at->timezone('Europe/Paris')->format('d/m/Y') }}</span>
        </li>
      @empty
        <li class="px-4 py-3 text-zinc-500">Aucun litige tranché.</li>
      @endforelse
    </ul>
  </section>
</div>
