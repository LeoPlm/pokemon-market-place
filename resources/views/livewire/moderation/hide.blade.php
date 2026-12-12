<?php

use App\Actions\Moderation\HideContent;
use App\Models\Comment;
use App\Models\Listing;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Bouton « Masquer » réservé à l'équipe, sur une annonce ou un commentaire (US-21, RG-12) : demande un motif,
 * envoyé à l'auteur, sans passer par un signalement.
 */
new class extends Component {
    #[Locked]
    public Listing|Comment $content;

    public bool $open = false;

    public string $reason = '';

    public function hide(HideContent $hide): void
    {
        $this->authorize('hide', $this->content);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motif']);

        $hide->handle(auth()->user(), $this->content, trim($this->reason));
        $this->open = false;

        if ($this->content instanceof Listing) {
            $this->redirect($this->content->url(), navigate: true);

            return;
        }

        $this->dispatch('content-hidden');
    }
}; ?>

<div>
  @if ($open)
    <form wire:submit="hide" class="flex min-w-64 flex-col gap-2 py-2">
      <flux:input wire:model="reason" size="sm" label="Motif communiqué à l'auteur" required />
      <div class="flex gap-2">
        <flux:button type="submit" size="xs" variant="danger">Masquer</flux:button>
        <flux:button size="xs" wire:click="$set('open', false)">Annuler</flux:button>
      </div>
    </form>
  @else
    <button type="button" wire:click="$set('open', true)" class="font-semibold text-red-700 hover:underline">Masquer
      (modération)</button>
  @endif
</div>
