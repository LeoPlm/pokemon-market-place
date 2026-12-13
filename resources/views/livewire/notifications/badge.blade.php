<?php

use Livewire\Volt\Component;

/*
 * Cloche du header (tâche n° 34) : nombre de notifications non lues, relu chaque minute (une requête COUNT).
 */
new class extends Component {
    public function with(): array
    {
        return ['unread' => auth()->user()->unreadNotifications()->count()];
    }
}; ?>

<a href="{{ route('notifications.index') }}" class="hover:text-brand relative" wire:navigate wire:poll.60s
  aria-label="Notifications ({{ $unread }} non lues)">
  <flux:icon.bell class="size-5" />
  @if ($unread > 0)
    <span
      class="bg-brand absolute -right-2 -top-2 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] font-semibold text-white"
      aria-hidden="true">{{ $unread > 99 ? '99+' : $unread }}</span>
  @endif
</a>
