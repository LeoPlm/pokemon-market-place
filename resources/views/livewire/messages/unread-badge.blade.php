<?php

use App\Models\Message;
use Livewire\Volt\Component;

/*
 * Lien « Messages (n) » du header (tâche n° 28) : nombre de messages reçus non lus, relu toutes les 30 secondes
 * (polling léger : une seule requête COUNT, pas de WebSocket).
 */
new class extends Component {
    public function with(): array
    {
        return ['unread' => Message::query()->unreadFor(auth()->user())->count()];
    }
}; ?>

<a href="{{ route('messages.index') }}" class="hover:text-brand" wire:navigate wire:poll.30s>
  Messages ({{ $unread }})<span class="sr-only"> non lus</span>
</a>
