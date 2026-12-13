<?php

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Notifications\DatabaseNotification;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Notifications du site (tâche n° 34) : la version courte des emails envoyés, pour l'utilisateur connecté seulement.
 */
new #[Title('Notifications')] class extends Component {
    use WithPagination;

    /**
     * @return LengthAwarePaginator<int, DatabaseNotification>
     */
    #[Computed]
    public function notifications(): LengthAwarePaginator
    {
        return auth()->user()->notifications()->paginate(15);
    }

    /** Ouvre la page liée et marque la notification comme lue. L'adresse vient de notre base, jamais du navigateur. */
    public function open(string $id): void
    {
        $notification = auth()->user()->notifications()->findOrFail($id);
        $notification->markAsRead();

        $this->redirect($notification->data['url'], navigate: true);
    }

    public function markAllAsRead(): void
    {
        auth()
            ->user()
            ->unreadNotifications()
            ->update(['read_at' => now()]);
        unset($this->notifications);
    }
}; ?>

<section class="w-full max-w-3xl space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <flux:heading size="xl" level="1">Notifications</flux:heading>
    @if ($this->notifications->contains(fn($notification) => $notification->unread()))
      <flux:button size="sm" wire:click="markAllAsRead">Tout marquer comme lu</flux:button>
    @endif
  </div>

  @if ($this->notifications->isEmpty())
    <p class="rounded-lg border border-dashed border-zinc-300 px-6 py-12 text-center text-sm text-zinc-500">
      Aucune notification pour le moment.
    </p>
  @else
    <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
      @foreach ($this->notifications as $notification)
        <li wire:key="notification-{{ $notification->id }}">
          <button type="button" wire:click="open('{{ $notification->id }}')" @class([
              'flex w-full items-start gap-3 px-4 py-3 text-left text-sm hover:bg-zinc-50 dark:hover:bg-zinc-700',
              'bg-brand-soft dark:bg-zinc-700/50' => $notification->unread(),
          ])>
            <span @class([
                'mt-1.5 size-2 shrink-0 rounded-full',
                'bg-brand' => $notification->unread(),
            ]) aria-hidden="true"></span>
            <span class="min-w-0 flex-1">
              <span class="block font-semibold">{{ $notification->data['title'] }}
                @if ($notification->unread())
                  <span class="sr-only">(non lue)</span>
                @endif
              </span>
              <span class="block break-words text-zinc-600 dark:text-zinc-300">{{ $notification->data['body'] }}</span>
            </span>
            <time class="shrink-0 text-xs text-zinc-500"
              datetime="{{ $notification->created_at->toIso8601String() }}">{{ $notification->created_at->diffForHumans() }}</time>
          </button>
        </li>
      @endforeach
    </ul>
    {{ $this->notifications->links() }}
  @endif
</section>
