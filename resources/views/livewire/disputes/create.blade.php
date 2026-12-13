<?php

use App\Actions\Disputes\OpenDispute;
use App\Enums\DisputeReason;
use App\Models\Dispute;
use App\Models\Order;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * Ouvrir un litige (tâche n° 33, RG-25, US-08) : l'acheteur, sur une commande expédiée et pas encore confirmée.
 * Motif, description et photos facultatives (carte abîmée, non conforme). Les fonds sont gelés dès l'ouverture.
 */
new #[Layout('components.layouts.public')] class extends Component {
    use WithFileUploads;

    #[Locked]
    public Order $order;

    public string $reason = '';

    public string $description = '';

    /** @var array<int, \Livewire\Features\SupportFileUploads\TemporaryUploadedFile> */
    public array $photos = [];

    public function mount(Order $order): void
    {
        $this->authorize('create', [Dispute::class, $order]);
        $this->order = $order;
    }

    public function rendering(View $view): void
    {
        $view->title('Signaler un problème');
    }

    public function open(OpenDispute $open): void
    {
        $this->authorize('create', [Dispute::class, $this->order]);

        $validated = $this->validate(
            [
                'reason' => ['required', Rule::enum(DisputeReason::class)],
                'description' => ['required', 'string', 'min:20', 'max:2000'],
                'photos' => ['array', 'max:' . config('marketplace.disputes.max_photos')],
                // RG-08 : mêmes formats et poids que les photos d'annonce ; le type MIME réel est vérifié
                'photos.*' => ['image', 'mimes:jpeg,png,webp', 'max:5120'],
            ],
            [],
            ['reason' => 'motif', 'photos.*' => 'photo'],
        );

        $dispute = $open->handle(auth()->user(), $this->order, DisputeReason::from($validated['reason']), trim($validated['description']), $this->photos);

        $this->redirectRoute('disputes.show', $dispute, navigate: true);
    }
}; ?>

<div class="mx-auto w-full max-w-2xl px-4 pb-16 pt-8 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="text-xs text-zinc-500">
    <a href="{{ route('orders.show', $order) }}" class="hover:text-brand" wire:navigate>Commande n°
      {{ $order->id }}</a>
    / Signaler un problème
  </nav>
  <h1 class="font-display mt-2 text-2xl font-bold sm:text-[32px]">Signaler un problème</h1>
  <p class="mt-2 text-sm text-zinc-600">
    Le vendeur ne sera pas payé tant qu'un modérateur n'aura pas examiné le litige. Selon sa décision, vous serez
    intégralement remboursé (frais de protection compris) ou le vendeur sera payé.
  </p>

  <form wire:submit="open" class="mt-8 space-y-6">
    <flux:radio.group wire:model="reason" label="Quel est le problème ?">
      @foreach (DisputeReason::cases() as $case)
        <flux:radio :value="$case->value" :label="$case->label()" />
      @endforeach
    </flux:radio.group>

    <flux:textarea wire:model="description" label="Décrivez le problème" rows="5"
      placeholder="Ex. : la carte reçue présente un pli visible au verso, absent des photos de l'annonce." />

    <div>
      <flux:input type="file" wire:model="photos" multiple accept="image/jpeg,image/png,image/webp"
        label="Photos (facultatif, {{ config('marketplace.disputes.max_photos') }} au plus, 5 Mo chacune)" />
      <flux:error name="photos" />
      @foreach ($errors->get('photos.*') as $messages)
        <flux:error :message="$messages[0]" />
      @endforeach
    </div>

    <div class="flex gap-3">
      <flux:button type="submit" variant="primary">Ouvrir le litige</flux:button>
      <flux:button :href="route('orders.show', $order)" wire:navigate>Annuler</flux:button>
    </div>
  </form>
</div>
