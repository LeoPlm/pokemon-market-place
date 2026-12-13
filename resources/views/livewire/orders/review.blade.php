<?php

use App\Actions\Reviews\SubmitReview;
use App\Models\Order;
use App\Models\Review;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Notation du vendeur dans le détail d'une commande terminée (tâche n° 29, US-09) :
 * formulaire pour l'acheteur pendant 14 jours (RG-28), puis l'avis et la réponse du vendeur (RG-29).
 */
new class extends Component {
    #[Locked]
    public Order $order;

    public ?int $rating = null;

    public string $comment = '';

    public function submit(SubmitReview $submit): void
    {
        $this->authorize('create', [Review::class, $this->order]);
        $this->comment = trim($this->comment);

        $this->validate(
            [
                'rating' => ['required', 'integer', 'between:1,5'],
                'comment' => ['nullable', 'string', 'max:' . config('marketplace.reviews.max_length')],
            ],
            ['rating.required' => 'Choisissez une note de 1 à 5 étoiles.'],
            ['rating' => 'note', 'comment' => 'avis'],
        );

        $submit->handle($this->order, $this->rating, $this->comment !== '' ? $this->comment : null);
        $this->order->unsetRelation('review');
    }
}; ?>

<div>
  @php($review = $order->review)

  @if ($review)
    <section class="rounded-lg border border-zinc-200 bg-white p-5">
      <h2 class="mb-4 text-base font-semibold text-zinc-900">Avis sur le vendeur</h2>
      <livewire:reviews.card :review="$review" :key="'review-' . $review->id" />
    </section>
  @elsecan('create', [App\Models\Review::class, $order])
    <section class="rounded-lg border border-zinc-200 bg-white p-5">
      <h2 class="text-base font-semibold text-zinc-900">Notez {{ $order->seller()?->username }}</h2>
      <p class="mt-1 text-sm text-zinc-500">
        Votre avis aide les autres acheteurs. Possible jusqu'au
        {{ $order->reviewDeadline()->timezone('Europe/Paris')->format('d/m/Y') }}, une seule fois.
      </p>

      <form wire:submit="submit" class="mt-4 flex flex-col items-start gap-4">
        {{-- Vrais boutons radio (clavier, lecteurs d'écran), dessinés en étoiles --}}
        <fieldset x-data="{ rating: $wire.entangle('rating'), hover: 0 }">
          <legend class="text-sm font-medium text-zinc-900">Votre note</legend>
          <div class="mt-1 flex" x-on:mouseleave="hover = 0">
            @foreach (range(1, 5) as $value)
              <label class="cursor-pointer px-0.5 text-3xl leading-none" x-on:mouseenter="hover = {{ $value }}">
                <input type="radio" name="rating" value="{{ $value }}" x-model.number="rating"
                  class="peer sr-only">
                <span class="peer-focus-visible:outline-brand rounded peer-focus-visible:outline-2"
                  x-bind:class="(hover || rating || 0) >= {{ $value }} ? 'text-highlight' : 'text-zinc-300'"
                  aria-hidden="true">★</span>
                <span class="sr-only">{{ $value }} {{ $value > 1 ? 'étoiles' : 'étoile' }}</span>
              </label>
            @endforeach
          </div>
          <flux:error name="rating" />
        </fieldset>

        <flux:textarea wire:model="comment" label="Votre avis (facultatif)" rows="3"
          maxlength="{{ config('marketplace.reviews.max_length') }}" placeholder="Carte conforme, envoi soigné…" />
        <flux:button type="submit" variant="primary">Publier mon avis</flux:button>
      </form>
    </section>
  @endif
</div>
