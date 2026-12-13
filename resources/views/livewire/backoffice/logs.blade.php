<?php

use App\Models\ModerationLog;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Back-office : journal de modération (qui a fait quoi, sur quoi, quand et pourquoi).
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    use WithPagination;

    public function rendering(View $view): void
    {
        $view->title('Journal de modération');
    }

    /**
     * @return LengthAwarePaginator<int, ModerationLog>
     */
    #[Computed]
    public function logs(): LengthAwarePaginator
    {
        return ModerationLog::query()->with('moderator')->latest('id')->paginate(30);
    }
}; ?>

<div class="space-y-6">
  <h1 class="font-display text-[32px] font-bold">Journal de modération</h1>

  <div class="overflow-x-auto rounded-lg border border-zinc-200">
    <table class="w-full text-left text-sm">
      <thead class="bg-brand-soft text-xs font-semibold text-zinc-900">
        <tr>
          <th scope="col" class="px-4 py-3">Date</th>
          <th scope="col" class="px-4 py-3">Par</th>
          <th scope="col" class="px-4 py-3">Action</th>
          <th scope="col" class="px-4 py-3">Élément</th>
          <th scope="col" class="px-4 py-3">Motif</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-zinc-100">
        @forelse ($this->logs as $log)
          <tr wire:key="log-{{ $log->id }}">
            <td class="whitespace-nowrap px-4 py-3">
              {{ $log->created_at->timezone('Europe/Paris')->format('d/m/Y H\hi') }}
            </td>
            <td class="px-4 py-3">{{ $log->moderator?->username ?? 'automatique' }}</td>
            <td class="px-4 py-3">{{ $log->action->label() }}</td>
            <td class="px-4 py-3">{{ class_basename($log->subject_type) }} n° {{ $log->subject_id }}</td>
            <td class="px-4 py-3 text-zinc-600">{{ $log->reason }}</td>
          </tr>
        @empty
          <tr>
            <td colspan="5" class="px-4 py-8 text-center text-zinc-500">Aucune action pour le moment.</td>
          </tr>
        @endforelse
      </tbody>
    </table>
  </div>

  {{ $this->logs->links() }}
</div>
