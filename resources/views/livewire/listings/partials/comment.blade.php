{{-- Un commentaire ou une réponse (maquette 03). Variables du composant listings.comments : $listing, $canWrite. --}}
<article class="flex gap-3">
  <span
    class="bg-brand-muted text-brand flex size-8 shrink-0 items-center justify-center rounded-full text-xs font-semibold"
    aria-hidden="true">{{ $comment->user->initials() }}</span>
  <div class="min-w-0 flex-1">
    <p class="flex flex-wrap items-center gap-2 text-[13px]">
      <span class="font-semibold text-zinc-900">{{ $comment->user->username }}</span>
      @if ($comment->user_id === $listing->seller_id)
        <x-badge tone="solid">Vendeur</x-badge>
      @endif
      <time class="text-xs text-zinc-500"
        datetime="{{ $comment->created_at->toIso8601String() }}">{{ $comment->created_at->diffForHumans() }}</time>
    </p>
    <p class="mt-1 whitespace-pre-line break-words text-sm text-zinc-900">{{ $comment->content }}</p>

    <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-zinc-500">
      @if ($canWrite)
        <button type="button" wire:click="startReply({{ $comment->parent_id ?? $comment->id }})"
          class="hover:text-brand font-semibold">Répondre</button>
      @endif
      @can('delete', $comment)
        <button type="button" wire:click="delete({{ $comment->id }})"
          wire:confirm="Supprimer ce commentaire{{ $comment->parent_id === null ? ' et ses réponses' : '' }} ?"
          class="hover:text-red-700">Supprimer</button>
      @endcan
      @can('create', [App\Models\Report::class, $comment])
        <a href="{{ route('reports.comment', $comment) }}" class="hover:text-brand" wire:navigate>Signaler</a>
      @endcan
      @can('hide', $comment)
        <livewire:moderation.hide :content="$comment" :key="'hide-' . $comment->id" />
      @endcan
    </div>
  </div>
</article>
