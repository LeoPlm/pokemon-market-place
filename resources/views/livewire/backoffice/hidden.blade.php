<?php

use App\Actions\Moderation\RestoreContent;
use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Back-office : contenus masqués (annonces et commentaires), avec leur motif, et le bouton « Réafficher ».
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    public ?string $notice = null;

    public function rendering(View $view): void
    {
        $view->title('Contenus masqués');
    }

    /**
     * @return Collection<int, Listing>
     */
    #[Computed]
    public function listings(): Collection
    {
        return Listing::query()
            ->where('status', ListingStatus::Hidden)
            ->with(['card.set', 'seller'])
            ->latest('updated_at')
            ->get();
    }

    /**
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return Comment::query()
            ->where('is_hidden', true)
            ->with(['user', 'listing.card.set'])
            ->latest('updated_at')
            ->get();
    }

    /**
     * Motif du dernier masquage de chaque annonce, lu dans le journal de modération (une seule requête).
     *
     * @return \Illuminate\Support\Collection<int, string|null>
     */
    #[Computed]
    public function listingReasons(): \Illuminate\Support\Collection
    {
        return ModerationLog::query()->where('action', ModerationAction::ListingHidden)->where('subject_type', new Listing()->getMorphClass())->whereIn('subject_id', $this->listings->modelKeys())->orderBy('id')->pluck('reason', 'subject_id');
    }

    public function restoreListing(int $id, RestoreContent $restore): void
    {
        $listing = Listing::findOrFail($id);
        $this->authorize('unhide', $listing);
        $restore->handle(auth()->user(), $listing);
        $this->done();
    }

    public function restoreComment(int $id, RestoreContent $restore): void
    {
        $comment = Comment::findOrFail($id);
        $this->authorize('unhide', $comment);
        $restore->handle(auth()->user(), $comment);
        $this->done();
    }

    private function done(): void
    {
        $this->notice = 'Le contenu est de nouveau visible.';
        unset($this->listings, $this->comments, $this->listingReasons);
    }
}; ?>

<div class="space-y-8">
  <h1 class="font-display text-[32px] font-bold">Contenus masqués</h1>

  @if ($notice)
    <flux:callout variant="success" icon="check-circle" :heading="$notice" />
  @endif

  <section class="space-y-3">
    <h2 class="font-display text-xl font-bold">Annonces ({{ $this->listings->count() }})</h2>
    @forelse ($this->listings as $listing)
      <div wire:key="listing-{{ $listing->id }}"
        class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 sm:flex-row sm:items-center">
        <div class="min-w-0 flex-1">
          <p class="font-semibold">{{ $listing->card->title() }} · {{ $listing->formattedPrice() }}</p>
          <p class="text-sm text-zinc-500">Vendeur {{ $listing->seller->username }} · motif :
            {{ $this->listingReasons[$listing->id] ?? 'masquage automatique' }}</p>
        </div>
        <div class="flex gap-2">
          <flux:button size="sm" :href="$listing->url()" target="_blank">Voir</flux:button>
          <flux:button size="sm" variant="primary" wire:click="restoreListing({{ $listing->id }})">Réafficher
          </flux:button>
        </div>
      </div>
    @empty
      <p class="text-sm text-zinc-500">Aucune annonce masquée.</p>
    @endforelse
  </section>

  <section class="space-y-3">
    <h2 class="font-display text-xl font-bold">Commentaires ({{ $this->comments->count() }})</h2>
    @forelse ($this->comments as $comment)
      <div wire:key="comment-{{ $comment->id }}"
        class="flex flex-col gap-3 rounded-lg border border-zinc-200 p-4 sm:flex-row sm:items-center">
        <div class="min-w-0 flex-1">
          <p class="text-sm">« {{ $comment->content }} »</p>
          <p class="text-sm text-zinc-500">{{ $comment->user->username }} sur
            {{ $comment->listing->card->title() }} · motif : {{ $comment->hidden_reason }}</p>
        </div>
        <flux:button size="sm" variant="primary" wire:click="restoreComment({{ $comment->id }})">Réafficher
        </flux:button>
      </div>
    @empty
      <p class="text-sm text-zinc-500">Aucun commentaire masqué.</p>
    @endforelse
  </section>
</div>
