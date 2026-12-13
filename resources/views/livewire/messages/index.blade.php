<?php

use App\Actions\Messaging\SendMessage;
use App\Actions\Messaging\StartConversation;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Messagerie privée acheteur-vendeur (tâche n° 28, RG-31, maquette Figma 07) : la liste des conversations à gauche,
 * le fil de discussion à droite. Pas de WebSocket (interdit par le sujet) : la page se relit toute seule toutes
 * les 5 secondes (wire:poll) et marque comme lus les messages reçus affichés.
 *
 * Deux adresses :
 * - /messages/{conversation?} : la messagerie, une conversation ouverte ou non (seuls ses participants : Policy) ;
 * - /messages/annonce/{listing} : « Contacter le vendeur ». Si la conversation existe, on y va ; sinon un fil vide
 *   s'affiche, et la conversation n'est créée qu'au premier message (aucune écriture sur un simple GET).
 */
new #[Layout('components.layouts.public')] class extends Component {
    #[Locked]
    public ?Conversation $conversation = null;

    /** Annonce d'une conversation pas encore créée (mode brouillon). */
    #[Locked]
    public ?Listing $draftListing = null;

    public string $content = '';

    public function mount(?Conversation $conversation = null, ?Listing $listing = null): void
    {
        // Paramètre absent de l'adresse : le conteneur injecte un modèle vide (exists = false), pas null
        if ($listing?->exists) {
            $existing = Conversation::query()->where('listing_id', $listing->id)->where('buyer_id', auth()->id())->first();

            if ($existing !== null) {
                $this->redirectRoute('messages.index', $existing, navigate: true);

                return;
            }

            $this->authorize('create', [Conversation::class, $listing]);
            $this->draftListing = $listing;

            return;
        }

        if ($conversation?->exists) {
            $this->authorize('view', $conversation);
            $this->conversation = $conversation;
            $this->markAsRead();
        }
    }

    public function rendering(View $view): void
    {
        $view->title('Messages');
    }

    /**
     * Les conversations de l'utilisateur, la plus récente en premier. Celles sans message (ouvertes par un acheteur
     * qui n'a encore rien écrit) n'apparaissent que chez lui.
     *
     * @return Collection<int, Conversation>
     */
    #[Computed]
    public function conversations(): Collection
    {
        $user = auth()->user();

        return Conversation::query()
            ->involving($user)
            ->where(fn($q) => $q->where('buyer_id', $user->id)->orWhereHas('messages'))
            ->with(['buyer', 'listing.seller', 'listing.card.set', 'listing.photos' => fn(HasMany $photos) => $photos->where('position', 1), 'latestMessage'])
            ->withCount(['messages as unread_count' => fn($q) => $q->whereNull('read_at')->where('sender_id', '!=', $user->id)])
            ->latest('updated_at')
            ->get();
    }

    /**
     * @return Collection<int, Message>
     */
    #[Computed]
    public function messages(): Collection
    {
        return $this->conversation?->messages()->get() ?? collect();
    }

    /**
     * Appelé par wire:poll : relit la page et marque comme lus les nouveaux messages reçus.
     */
    public function refresh(): void
    {
        $this->markAsRead();
    }

    public function send(SendMessage $send, StartConversation $start): void
    {
        $max = (int) config('marketplace.messages.max_length');
        $this->validate(['content' => ['required', 'string', 'max:' . $max]], [], ['content' => 'message']);

        if ($this->draftListing !== null) {
            $this->authorize('create', [Conversation::class, $this->draftListing]);
            $conversation = $start->handle(auth()->user(), $this->draftListing);
        } else {
            $conversation = $this->conversation ?? abort(404);
        }

        $this->authorize('sendMessage', $conversation);
        $send->handle(auth()->user(), $conversation, trim($this->content));
        $this->reset('content');

        if ($this->draftListing !== null) {
            $this->redirectRoute('messages.index', $conversation, navigate: true);
        }

        unset($this->messages, $this->conversations);
    }

    private function markAsRead(): void
    {
        $this->conversation
            ?->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', auth()->id())
            ->update(['read_at' => now()]);

        unset($this->messages, $this->conversations);
    }
}; ?>

@php
  $user = auth()->user();
  $threadListing = $conversation?->listing ?? $draftListing;
  $other = $conversation?->otherParticipant($user) ?? $draftListing?->seller;
@endphp

<div class="max-w-page mx-auto w-full px-4 pb-16 pt-8 sm:px-6" wire:poll.5s="refresh">
  <h1 class="sr-only">Messages</h1>

  <div
    class="grid min-h-[560px] overflow-hidden rounded-lg border border-zinc-200 bg-white md:grid-cols-[300px_1fr] lg:grid-cols-[380px_1fr]">
    {{-- Liste des conversations (masquée sur mobile quand un fil est ouvert) --}}
    <section aria-label="Conversations" @class([
        'border-zinc-200 md:border-r',
        'hidden md:block' => $threadListing !== null,
    ])>
      <h2 class="font-display border-b border-zinc-200 px-5 py-4 text-xl font-bold">Messages</h2>

      @forelse ($this->conversations as $item)
        @php
          $itemOther = $item->otherParticipant($user);
          $photo = $item->listing->photos->first();
        @endphp
        <a href="{{ route('messages.index', $item) }}" wire:navigate wire:key="conversation-{{ $item->id }}"
          @class([
              'flex items-center gap-3 border-b border-zinc-100 px-5 py-4 hover:bg-zinc-50',
              'bg-brand-soft' => $conversation?->is($item),
          ])>
          <div class="h-12 w-10 shrink-0 overflow-hidden rounded bg-zinc-100">
            @if ($photo)
              <img src="{{ $photo->thumbnailUrl() }}" alt="" class="size-full object-cover">
            @endif
          </div>
          <div class="min-w-0 flex-1">
            <p class="text-sm font-semibold text-zinc-900">{{ $itemOther->username }}</p>
            <p class="truncate text-xs text-zinc-500">{{ $item->listing->card->title() }}</p>
            <p @class([
                'truncate text-sm',
                'font-semibold text-zinc-900' => $item->unread_count > 0,
                'text-zinc-600' => $item->unread_count === 0,
            ])>{{ $item->latestMessage?->content ?? 'Aucun message' }}</p>
          </div>
          @if ($item->unread_count > 0)
            <span class="bg-brand size-2.5 shrink-0 rounded-full" aria-hidden="true"></span>
            <span class="sr-only">{{ $item->unread_count }} message(s) non lu(s)</span>
          @endif
        </a>
      @empty
        <p class="px-5 py-10 text-center text-sm text-zinc-500">
          Aucune conversation. Pour poser une question, utilisez « Contacter le vendeur » sur une annonce.
        </p>
      @endforelse
    </section>

    {{-- Fil de discussion --}}
    <section aria-label="Conversation" @class(['flex flex-col', 'hidden md:flex' => $threadListing === null])>
      @if ($threadListing)
        <header class="flex items-center gap-3 border-b border-zinc-200 px-5 py-4">
          <a href="{{ route('messages.index') }}" class="text-sm text-zinc-500 md:hidden" wire:navigate
            aria-label="Retour aux conversations">←</a>
          <div class="min-w-0 flex-1">
            <p class="truncate font-semibold text-zinc-900">{{ $other?->username }} ·
              {{ $threadListing->card->title() }}</p>
            <p class="text-xs text-zinc-500">{{ $threadListing->formattedPrice() }} ·
              {{ $threadListing->conditionLabel() }} · {{ $threadListing->edition->label() }}</p>
          </div>
          <flux:button size="sm" :href="$threadListing->url()" wire:navigate>Voir l'annonce</flux:button>
        </header>

        <ol class="flex flex-1 flex-col gap-3 overflow-y-auto px-5 py-5" aria-live="polite">
          @forelse ($this->messages as $message)
            @php
              $mine = $message->sender_id === $user->id;
            @endphp
            <li wire:key="message-{{ $message->id }}" @class([
                'max-w-[80%] rounded-lg px-4 py-2.5 text-sm',
                'bg-brand self-end text-white' => $mine,
                'self-start bg-zinc-100 text-zinc-900' => !$mine,
            ])>
              {{-- Texte brut échappé : jamais de HTML interprété (XSS) ; les retours à la ligne sont gardés --}}
              <p class="whitespace-pre-line break-words">{{ $message->content }}</p>
              <p @class([
                  'mt-1 text-[11px]',
                  'text-white/80' => $mine,
                  'text-zinc-500' => !$mine,
              ])>
                <span class="sr-only">{{ $mine ? 'Vous' : $other?->username }}, </span>
                {{ $message->created_at->timezone('Europe/Paris')->format('d/m H\hi') }}
                @if ($mine && $message->read_at)
                  · lu
                @endif
              </p>
            </li>
          @empty
            <li class="m-auto text-center text-sm text-zinc-500">
              Posez votre question à {{ $other?->username }} : état de la carte, photo supplémentaire, envoi groupé…
            </li>
          @endforelse
        </ol>

        @can($conversation ? 'sendMessage' : 'create', $conversation ?? [App\Models\Conversation::class, $draftListing])
          <form wire:submit="send" class="flex items-start gap-3 border-t border-zinc-200 px-5 py-4">
            <div class="flex-1">
              <flux:textarea wire:model="content" rows="1" resize="vertical" placeholder="Écrire un message…"
                aria-label="Votre message" maxlength="{{ config('marketplace.messages.max_length') }}" />
              <flux:error name="content" />
            </div>
            <flux:button type="submit" variant="primary">Envoyer</flux:button>
          </form>
        @else
          <p class="border-t border-zinc-200 px-5 py-4 text-sm text-zinc-500">Vous ne pouvez plus écrire dans cette
            conversation.</p>
        @endcan
      @else
        <p class="m-auto px-5 text-center text-sm text-zinc-500">Choisissez une conversation.</p>
      @endif
    </section>
  </div>
</div>
