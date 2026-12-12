<?php

use App\Actions\Comments\PostComment;
use App\Enums\ListingStatus;
use App\Models\Comment;
use App\Models\Listing;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Volt\Component;

/*
 * « Questions et commentaires » de la fiche annonce (tâche n° 30, US-11, RG-30, maquette 03) : questions publiques,
 * réponses sur un niveau, badge « Vendeur ». Un visiteur lit ; un compte actif écrit ; l'auteur supprime.
 * Le contenu est toujours affiché échappé ({{ }}).
 */
new class extends Component {
    #[Locked]
    public Listing $listing;

    public string $content = '';

    /** Question à laquelle on répond, et le texte de la réponse. */
    public ?int $replyingTo = null;

    public string $reply = '';

    /**
     * Questions visibles, avec leurs réponses visibles : 4 requêtes, quel que soit leur nombre.
     *
     * @return Collection<int, Comment>
     */
    #[Computed]
    public function comments(): Collection
    {
        return Comment::query()
            ->where('listing_id', $this->listing->id)
            ->whereNull('parent_id')
            ->where('is_hidden', false)
            ->with(['user', 'replies' => fn($replies) => $replies->where('is_hidden', false)->oldest()->oldest('id')->with('user')])
            ->oldest()
            ->oldest('id')
            ->get();
    }

    /** On ne commente plus une annonce vendue, retirée ou masquée. */
    #[Computed]
    public function open(): bool
    {
        return in_array($this->listing->status, [ListingStatus::Available, ListingStatus::Reserved], true);
    }

    public function post(PostComment $post): void
    {
        $this->content = trim($this->content);
        $this->publish($post, 'content', null);
        $this->reset('content');
    }

    public function startReply(int $commentId): void
    {
        [$this->replyingTo, $this->reply] = [$commentId, ''];
        $this->resetValidation();
    }

    public function postReply(PostComment $post): void
    {
        $this->reply = trim($this->reply);
        // La question doit être une question visible de CETTE annonce
        $parent = $this->comments->firstWhere('id', $this->replyingTo);
        abort_if($parent === null, 404);

        $this->publish($post, 'reply', $parent);
        $this->reset('replyingTo', 'reply');
    }

    public function delete(int $commentId): void
    {
        $comment = $this->listing->comments()->findOrFail($commentId);
        $this->authorize('delete', $comment);

        $comment->delete();
        unset($this->comments);
    }

    #[On('content-hidden')]
    public function refreshComments(): void
    {
        unset($this->comments);
    }

    private function publish(PostComment $post, string $field, ?Comment $parent): void
    {
        $this->authorize('create', Comment::class);
        abort_unless($this->open, 403);

        $this->validate([$field => ['required', 'string', 'max:' . config('marketplace.comments.max_length')]], [], [$field => 'commentaire']);

        $post->handle(auth()->user(), $this->listing, $this->{$field}, $parent);
        unset($this->comments);
    }
}; ?>

@php
  $comments = $this->comments;
  $total = $comments->count() + $comments->sum(fn($comment) => $comment->replies->count());
  $canWrite = $this->open && auth()->user()?->can('create', App\Models\Comment::class);
@endphp

<section id="commentaires" class="scroll-mt-6 pb-10" aria-labelledby="titre-commentaires">
  <h2 id="titre-commentaires" class="text-xl font-bold text-zinc-900">Questions et commentaires ({{ $total }})</h2>

  <ul class="mt-4 space-y-4">
    @forelse ($comments as $comment)
      <li wire:key="comment-{{ $comment->id }}" class="space-y-3">
        @include('livewire.listings.partials.comment', ['comment' => $comment])

        @if ($comment->replies->isNotEmpty())
          <ul class="space-y-3 pl-12">
            @foreach ($comment->replies as $reply)
              <li wire:key="comment-{{ $reply->id }}">
                @include('livewire.listings.partials.comment', ['comment' => $reply])
              </li>
            @endforeach
          </ul>
        @endif

        @if ($replyingTo === $comment->id && $canWrite)
          <form wire:submit="postReply" class="flex flex-col gap-3 pl-12 sm:flex-row sm:items-start">
            <div class="flex-1">
              <flux:input wire:model="reply" aria-label="Votre réponse" placeholder="Votre réponse publique…"
                maxlength="{{ config('marketplace.comments.max_length') }}" autofocus required />
              <flux:error name="reply" />
            </div>
            <flux:button type="submit" variant="primary">Répondre</flux:button>
          </form>
        @endif
      </li>
    @empty
      <li class="text-sm text-zinc-500">Aucune question pour le moment.</li>
    @endforelse
  </ul>

  <div class="mt-4 max-w-[1100px]">
    @if ($canWrite)
      <form wire:submit="post" class="flex flex-col gap-3 sm:flex-row sm:items-start">
        <div class="flex-1">
          <flux:input wire:model="content" aria-label="Poser une question publique"
            placeholder="Poser une question publique…" maxlength="{{ config('marketplace.comments.max_length') }}"
            required />
          <flux:error name="content" />
        </div>
        <flux:button type="submit" variant="primary">Publier</flux:button>
      </form>
    @elseif (!$this->open)
      <p class="text-sm text-zinc-500">Les commentaires sont fermés : cette annonce n'est plus en vente.</p>
    @elseif (auth()->guest())
      <p class="text-sm text-zinc-500">
        <a href="{{ route('login') }}" class="text-brand font-semibold hover:underline" wire:navigate>Connectez-vous</a>
        pour poser une question.
      </p>
    @elseif (!auth()->user()->hasVerifiedEmail())
      <p class="text-sm text-zinc-500">Vérifiez votre adresse email pour pouvoir commenter.</p>
    @endif
  </div>
</section>
