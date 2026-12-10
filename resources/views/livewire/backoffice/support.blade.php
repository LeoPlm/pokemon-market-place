<?php

use App\Models\SupportRequest;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Back-office : réclamations du SAV (RG-27). La réponse se fait par email ; ici on les suit et on les clôt.
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    use WithPagination;

    public function rendering(View $view): void
    {
        $view->title('SAV');
    }

    /**
     * @return LengthAwarePaginator<int, SupportRequest>
     */
    #[Computed]
    public function requests(): LengthAwarePaginator
    {
        return SupportRequest::query()->orderByRaw("status = 'open' desc")->latest()->latest('id')->paginate(20);
    }

    public function close(int $id): void
    {
        $this->authorize('access-backoffice');
        SupportRequest::query()
            ->whereKey($id)
            ->update(['status' => 'closed']);
        unset($this->requests);
    }
}; ?>

<div class="space-y-6">
  <h1 class="font-display text-[32px] font-bold">SAV</h1>
  <p class="text-sm text-zinc-500">Réclamations envoyées à {{ config('marketplace.support.email') }}.</p>

  <ul class="space-y-3">
    @forelse ($this->requests as $request)
      <li wire:key="support-{{ $request->id }}" class="rounded-lg border border-zinc-200 p-5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <p class="font-semibold">{{ $request->subject }}</p>
          <flux:badge :color="$request->isOpen() ? 'amber' : 'zinc'" size="sm">
            {{ $request->isOpen() ? 'À traiter' : 'Traitée' }}</flux:badge>
        </div>
        <p class="mt-1 text-xs text-zinc-500">
          {{ $request->name }} &lt;{{ $request->email }}&gt; ·
          {{ $request->created_at->timezone('Europe/Paris')->format('d/m/Y H\hi') }}
          @if ($request->order_id)
            · <a href="{{ route('orders.show', $request->order_id) }}" class="text-brand hover:underline">commande n°
              {{ $request->order_id }}</a>
          @endif
        </p>
        <p class="mt-3 whitespace-pre-line text-sm">{{ $request->message }}</p>
        <div class="mt-3 flex gap-2">
          <flux:button size="xs"
            :href="'mailto:' . $request->email . '?subject=' . rawurlencode('Re: ' . $request->subject)">
            Répondre</flux:button>
          @if ($request->isOpen())
            <flux:button size="xs" wire:click="close({{ $request->id }})">Marquer traitée</flux:button>
          @endif
        </div>
      </li>
    @empty
      <li class="text-sm text-zinc-500">Aucune réclamation.</li>
    @endforelse
  </ul>

  {{ $this->requests->links() }}
</div>
