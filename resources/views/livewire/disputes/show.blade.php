<?php

use App\Actions\Disputes\ResolveDispute;
use App\Enums\DisputeDecision;
use App\Enums\DisputeStatus;
use App\Models\Dispute;
use App\Models\DisputeMessage;
use App\Support\Money;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Stripe\Exception\ApiErrorException;

/*
 * Détail d'un litige (tâche n° 33) : motif, description et photos, fil d'échange entre l'acheteur, le vendeur
 * et l'équipe (wire:poll), et pour l'équipe la décision (RG-26) : rembourser l'acheteur ou verser au vendeur,
 * avec une justification obligatoire (décision tracée).
 */
new #[Layout('components.layouts.public')] class extends Component {
    #[Locked]
    public Dispute $dispute;

    public string $content = '';

    public string $decision = '';

    public string $justification = '';

    public ?string $notice = null;

    public bool $noticeIsError = false;

    public function mount(Dispute $dispute): void
    {
        $this->authorize('view', $dispute);
        $this->dispute = $dispute;
    }

    public function rendering(View $view): void
    {
        $view->title('Litige — commande n° ' . $this->dispute->order_id);
    }

    public function reply(): void
    {
        $this->authorize('reply', $this->dispute);
        $this->validate(['content' => ['required', 'string', 'max:2000']], [], ['content' => 'message']);

        // Anti-spam : même quota que la messagerie (marketplace.messages.per_minute)
        $key = 'dispute-reply:' . auth()->id();
        if (RateLimiter::tooManyAttempts($key, (int) config('marketplace.messages.per_minute'))) {
            throw ValidationException::withMessages(['content' => 'Vous envoyez trop de messages. Réessayez dans ' . RateLimiter::availableIn($key) . ' secondes.']);
        }
        RateLimiter::hit($key, 60);

        $message = new DisputeMessage(['content' => trim($this->content)]);
        $message->forceFill(['dispute_id' => $this->dispute->id, 'user_id' => auth()->id()])->save();
        $this->reset('content');
    }

    public function resolve(ResolveDispute $resolve): void
    {
        $this->authorize('resolve', $this->dispute);
        $validated = $this->validate(['decision' => ['required', Rule::enum(DisputeDecision::class)], 'justification' => ['required', 'string', 'min:10', 'max:1000']], [], ['justification' => 'justification']);

        try {
            $done = $resolve->handle(auth()->user(), $this->dispute, DisputeDecision::from($validated['decision']), trim($validated['justification']));
            [$this->notice, $this->noticeIsError] = $done ? ['Décision enregistrée : l\'acheteur et le vendeur sont prévenus.', false] : ['Ce litige a déjà été tranché.', true];
        } catch (ApiErrorException $e) {
            report($e);
            [$this->notice, $this->noticeIsError] = ['Le service de paiement ne répond pas : rien n\'a été modifié, réessayez dans un instant.', true];
        }

        $this->dispute->refresh();
    }

    public function with(): array
    {
        $dispute = $this->dispute->load(['order.buyer', 'order.listings.card.set', 'order.listings.seller', 'photos', 'messages.user', 'moderator']);

        return ['order' => $dispute->order, 'seller' => $dispute->order->seller()];
    }
}; ?>

<div class="max-w-page mx-auto w-full px-4 pb-16 pt-8 sm:px-6" @if ($dispute->status === DisputeStatus::Open) wire:poll.10s @endif>
  <nav aria-label="Fil d'Ariane" class="text-xs text-zinc-500">
    <a href="{{ route('orders.show', $order) }}" class="hover:text-brand" wire:navigate>Commande n°
      {{ $order->id }}</a> / Litige
  </nav>
  <div class="mt-2 flex flex-wrap items-center gap-3">
    <h1 class="font-display text-2xl font-bold sm:text-[32px]">Litige — {{ $dispute->reason->label() }}</h1>
    <flux:badge :color="$dispute->status === DisputeStatus::Open ? 'red' : 'zinc'" size="sm">
      {{ $dispute->status->label() }}</flux:badge>
  </div>
  <p class="mt-1 text-sm text-zinc-500">
    Commande n° {{ $order->id }} · acheteur {{ $order->buyer->username }} · vendeur {{ $seller?->username }} ·
    {{ Money::format($order->total) }} · ouvert le {{ $dispute->created_at->timezone('Europe/Paris')->format('d/m/Y') }}
  </p>

  @if ($notice)
    <div class="mt-6" role="status">
      <flux:callout :variant="$noticeIsError ? 'danger' : 'success'" :heading="$notice" />
    </div>
  @endif

  @if ($dispute->status === DisputeStatus::Resolved)
    <div class="bg-brand-soft border-brand-muted mt-6 rounded-lg border px-5 py-4 text-sm">
      <p class="font-semibold">Décision : {{ $dispute->decision->label() }}</p>
      <p class="mt-1 text-zinc-600">{{ $dispute->justification }}</p>
      <p class="mt-1 text-xs text-zinc-500">Par {{ $dispute->moderator?->username }} le
        {{ $dispute->resolved_at->timezone('Europe/Paris')->format('d/m/Y H\hi') }}</p>
    </div>
  @else
    <div class="bg-brand-soft border-brand-muted mt-6 rounded-lg border px-5 py-4 text-sm">
      <p class="font-semibold">Les fonds sont gelés jusqu'à la décision d'un modérateur.</p>
    </div>
  @endif

  <div class="mt-6 grid gap-6 lg:grid-cols-[1fr_380px]">
    <div class="space-y-6">
      <section class="rounded-lg border border-zinc-200 p-5">
        <h2 class="font-semibold">Description de l'acheteur</h2>
        <p class="mt-2 whitespace-pre-line text-sm text-zinc-700">{{ $dispute->description }}</p>
        @if ($dispute->photos->isNotEmpty())
          <ul class="mt-4 flex flex-wrap gap-3">
            @foreach ($dispute->photos as $photo)
              <li>
                <a href="{{ route('disputes.photo', [$dispute, $photo]) }}" target="_blank">
                  <img src="{{ route('disputes.photo', [$dispute, $photo]) }}"
                    alt="Photo jointe n° {{ $loop->iteration }}"
                    class="size-28 rounded border border-zinc-200 object-cover">
                </a>
              </li>
            @endforeach
          </ul>
        @endif
      </section>

      <section class="rounded-lg border border-zinc-200 p-5">
        <h2 class="font-semibold">Échanges</h2>
        <ol class="mt-4 space-y-3" aria-live="polite">
          @forelse ($dispute->messages as $message)
            @php
              $role =
                  $message->user_id === $order->buyer_id
                      ? 'Acheteur'
                      : ($message->user_id === $seller?->id
                          ? 'Vendeur'
                          : 'Modération');
            @endphp
            <li wire:key="dm-{{ $message->id }}" @class([
                'rounded-lg px-4 py-3 text-sm',
                'bg-brand-soft' => $role === 'Modération',
                'bg-zinc-50' => $role !== 'Modération',
            ])>
              <p class="text-xs text-zinc-500">
                <span class="font-semibold text-zinc-900">{{ $message->user->username }}</span> · {{ $role }}
                ·
                {{ $message->created_at->timezone('Europe/Paris')->format('d/m H\hi') }}
              </p>
              <p class="mt-1 whitespace-pre-line break-words">{{ $message->content }}</p>
            </li>
          @empty
            <li class="text-sm text-zinc-500">Aucun échange pour le moment.</li>
          @endforelse
        </ol>

        @can('reply', $dispute)
          <form wire:submit="reply" class="mt-4 space-y-3">
            <flux:textarea wire:model="content" rows="3" placeholder="Votre message…" aria-label="Votre message" />
            <flux:button type="submit">Envoyer</flux:button>
          </form>
        @endcan
      </section>
    </div>

    <aside class="space-y-6">
      <section class="rounded-lg border border-zinc-200 p-5 text-sm">
        <h2 class="font-semibold">Commande</h2>
        <ul class="mt-3 space-y-1">
          @foreach ($order->listings as $listing)
            <li class="flex justify-between gap-3"><span>{{ $listing->card->title() }}</span><span
                class="whitespace-nowrap">{{ $listing->formattedPrice() }}</span></li>
          @endforeach
        </ul>
        <p class="mt-3">Suivi : {{ $order->tracking_number }}</p>
        <p class="mt-1 font-semibold">Total payé : {{ Money::format($order->total) }}</p>
      </section>

      @can('resolve', $dispute)
        <section class="rounded-lg border border-zinc-200 p-5">
          <h2 class="font-semibold">Trancher le litige</h2>
          <form wire:submit="resolve" class="mt-4 space-y-4">
            <flux:radio.group wire:model="decision" label="Décision">
              <flux:radio value="refund_buyer"
                label="Rembourser l'acheteur ({{ Money::format($order->total) }}, frais de protection compris)" />
              <flux:radio value="pay_seller" label="Verser au vendeur ({{ Money::format($order->sellerPayout()) }})" />
            </flux:radio.group>
            <flux:textarea wire:model="justification" label="Justification (communiquée aux deux parties)"
              rows="3" />
            <flux:button type="submit" variant="primary" class="w-full"
              wire:confirm="Confirmer la décision ? L'argent sera envoyé immédiatement.">Enregistrer la décision
            </flux:button>
          </form>
        </section>
      @endcan
    </aside>
  </div>
</div>
