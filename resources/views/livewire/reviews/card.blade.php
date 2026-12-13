<?php

use App\Actions\Reviews\ReplyToReview;
use App\Models\Review;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Un avis (tâche n° 29, RG-28, RG-29) : note, texte, réponse du vendeur, et le formulaire de réponse pour le
 * vendeur noté (une seule fois). Utilisé par le détail de commande et le profil public.
 */
new class extends Component {
    #[Locked]
    public Review $review;

    public string $reply = '';

    public function sendReply(ReplyToReview $action): void
    {
        $this->authorize('reply', $this->review);
        $this->reply = trim($this->reply);
        $this->validate(['reply' => ['required', 'string', 'max:' . config('marketplace.reviews.max_length')]], [], ['reply' => 'réponse']);

        $action->handle($this->review, $this->reply);
        $this->reset('reply');
    }
}; ?>

<article class="space-y-2 text-sm">
  <header class="flex flex-wrap items-center gap-x-3 gap-y-1">
    <x-stars :rating="$review->rating" />
    <span class="font-semibold text-zinc-900">{{ $review->order->buyer->username }}</span>
    <time class="text-xs text-zinc-500" datetime="{{ $review->created_at->toDateString() }}">
      {{ $review->created_at->timezone('Europe/Paris')->format('d/m/Y') }}
    </time>
  </header>

  @if ($review->comment)
    <p class="whitespace-pre-line break-words text-zinc-900">{{ $review->comment }}</p>
  @endif

  @if ($review->seller_reply)
    <div class="border-brand-muted bg-brand-soft rounded-lg border px-4 py-3">
      <p class="flex items-center gap-2 text-xs text-zinc-500">
        <x-badge tone="solid">Vendeur</x-badge> a répondu le
        {{ $review->seller_replied_at->timezone('Europe/Paris')->format('d/m/Y') }}
      </p>
      <p class="mt-2 whitespace-pre-line break-words text-zinc-900">{{ $review->seller_reply }}</p>
    </div>
  @elsecan('reply', $review)
    <form wire:submit="sendReply" class="flex flex-col items-start gap-3 pt-1">
      <flux:textarea wire:model="reply" label="Votre réponse publique (une seule fois)" rows="2"
        maxlength="{{ config('marketplace.reviews.max_length') }}" required />
      <flux:button type="submit" size="sm" variant="primary">Répondre</flux:button>
    </form>
  @endif
</article>
