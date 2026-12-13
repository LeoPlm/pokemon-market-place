<?php

use App\Actions\Reports\SubmitReport;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\Report;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Signaler une annonce ou un commentaire (tâche n° 32, US-12, RG-13) : motif obligatoire dans une liste, précision
 * facultative, une seule fois par élément. Deux adresses mènent ici : /signaler/annonce/{id} et
 * /signaler/commentaire/{id}.
 */
new #[Layout('components.layouts.public')] class extends Component {
    #[Locked]
    public Listing|Comment $target;

    public string $reason = '';

    public string $description = '';

    #[Locked]
    public bool $sent = false;

    #[Locked]
    public bool $alreadyReported = false;

    public function mount(?Listing $listing = null, ?Comment $comment = null): void
    {
        $this->target = $comment?->exists ? $comment : $listing;

        // Contenu invisible pour cet utilisateur : 404, on ne révèle pas qu'il existe
        abort_unless(Gate::allows('view', $this->listing()), 404);
        abort_if($this->target instanceof Comment && $this->target->is_hidden, 404);
        $this->authorize('create', [Report::class, $this->target]);

        $this->alreadyReported = $this->target->reports()->where('reporter_id', auth()->id())->exists();
    }

    public function rendering(View $view): void
    {
        $view->title('Signaler un contenu');
    }

    public function listing(): Listing
    {
        return $this->target instanceof Listing ? $this->target : $this->target->listing;
    }

    public function submit(SubmitReport $submit): void
    {
        $this->authorize('create', [Report::class, $this->target]);

        $validated = $this->validate(
            [
                'reason' => ['required', Rule::in(config('marketplace.reports.reasons'))],
                'description' => ['nullable', 'string', 'max:1000', 'required_if:reason,Autre'],
            ],
            ['description.required_if' => 'Précisez le problème.'],
            ['reason' => 'motif', 'description' => 'précision'],
        );

        $key = 'report:' . auth()->id();
        if (RateLimiter::tooManyAttempts($key, (int) config('marketplace.reports.per_hour'))) {
            throw ValidationException::withMessages(['reason' => 'Vous avez envoyé beaucoup de signalements. Réessayez plus tard.']);
        }
        RateLimiter::hit($key, 3600);

        $this->sent = $submit->handle(auth()->user(), $this->target, $validated['reason'], trim($this->description) ?: null);
        $this->alreadyReported = !$this->sent;
    }
}; ?>

<div class="mx-auto w-full max-w-2xl px-4 pb-16 pt-8 sm:px-6">
  <h1 class="text-2xl font-bold sm:text-[32px]">
    {{ $target instanceof App\Models\Listing ? 'Signaler cette annonce' : 'Signaler ce commentaire' }}
  </h1>

  <div class="mt-4 rounded-lg border border-zinc-200 bg-zinc-50 p-4 text-sm">
    @if ($target instanceof App\Models\Comment)
      <p class="break-words">« {{ $target->content }} »</p>
      <p class="mt-1 text-zinc-500">{{ $target->user->username }}, sur {{ $this->listing()->card->title() }}</p>
    @else
      <p class="font-semibold">{{ $target->card->title() }} · {{ $target->formattedPrice() }}</p>
      <p class="mt-1 text-zinc-500">Vendue par {{ $target->seller->username }}</p>
    @endif
  </div>

  @if ($sent || $alreadyReported)
    <div class="mt-6 space-y-4" role="status">
      <flux:callout variant="{{ $sent ? 'success' : 'secondary' }}"
        icon="{{ $sent ? 'check-circle' : 'information-circle' }}"
        heading="{{ $sent ? 'Merci : votre signalement est transmis à la modération.' : 'Vous avez déjà signalé ce contenu : la modération va l\'examiner.' }}" />
      <flux:button :href="route('search')" wire:navigate>Retour aux annonces</flux:button>
    </div>
  @else
    <p class="mt-4 text-sm text-zinc-600">
      Votre signalement est confidentiel : l'auteur ne saura pas qui l'a envoyé. Un problème avec une commande ?
      <a href="{{ route('contact') }}" class="text-brand font-semibold hover:underline" wire:navigate>Contactez le
        SAV</a>.
    </p>

    <form wire:submit="submit" class="mt-6 space-y-5">
      <flux:radio.group wire:model="reason" label="Motif">
        @foreach (config('marketplace.reports.reasons') as $option)
          <flux:radio :value="$option" :label="$option" />
        @endforeach
      </flux:radio.group>

      <flux:textarea wire:model="description" label="Précisions (facultatif, sauf pour « Autre »)" rows="4"
        maxlength="1000" />

      <div class="flex flex-wrap gap-3">
        <flux:button type="submit" variant="primary">Envoyer le signalement</flux:button>
        <flux:button :href="$this->listing()->url()" wire:navigate>Annuler</flux:button>
      </div>
    </form>
  @endif
</div>
