<?php

use App\Actions\Support\SubmitSupportRequest;
use App\Models\Order;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Volt\Component;

/*
 * Contact / SAV (tâche n° 33, RG-27, US-26) : ouvert à tous, visiteurs compris. Adresse email du SAV affichée,
 * formulaire rattachable à une de ses commandes (acheteur ou vendeur). Anti-spam : champ piège (honeypot) invisible
 * pour un humain, et 3 envois par minute au plus.
 */
new #[Layout('components.layouts.public')] class extends Component {
    public string $name = '';

    public string $email = '';

    public string $subject = '';

    public string $message = '';

    public string $orderId = '';

    /** Champ piège : un robot le remplit, un humain ne le voit pas. */
    public string $website = '';

    public bool $sent = false;

    public function mount(): void
    {
        if ($user = auth()->user()) {
            $this->name = trim($user->first_name . ' ' . $user->last_name) ?: $user->username;
            $this->email = $user->email;
            $this->orderId = (string) request()->integer('commande') ?: '';
        }
    }

    public function rendering(View $view): void
    {
        $view->title('Contact et SAV');
    }

    /**
     * Les commandes de l'utilisateur, comme acheteur ou comme vendeur.
     *
     * @return Collection<int, Order>
     */
    #[Computed]
    public function orders(): Collection
    {
        $user = auth()->user();

        if ($user === null) {
            return collect();
        }

        return Order::query()->where(fn($q) => $q->where('buyer_id', $user->id)->orWhereHas('listings', fn($l) => $l->where('seller_id', $user->id)))->latest('paid_at')->limit(30)->get();
    }

    public function send(SubmitSupportRequest $submit): void
    {
        // Robot : on fait comme si tout s'était bien passé, sans rien enregistrer
        if ($this->website !== '') {
            $this->sent = true;

            return;
        }

        $key = 'support:' . request()->ip();
        if (RateLimiter::tooManyAttempts($key, 3)) {
            throw ValidationException::withMessages(['message' => 'Trop d\'envois. Réessayez dans une minute.']);
        }

        $validated = $this->validate(
            [
                'name' => ['required', 'string', 'max:100'],
                'email' => ['required', 'email', 'max:255'],
                'subject' => ['required', 'string', 'max:150'],
                'message' => ['required', 'string', 'min:20', 'max:5000'],
                // Liste blanche : seulement une de SES commandes
                'orderId' => ['nullable', Rule::in($this->orders->pluck('id')->all())],
            ],
            [],
            ['name' => 'nom', 'subject' => 'objet', 'orderId' => 'commande'],
        );
        RateLimiter::hit($key, 60);

        $order = $validated['orderId'] ? Order::find($validated['orderId']) : null;
        $submit->handle(
            auth()->user(),
            $order,
            collect($validated)
                ->only(['name', 'email', 'subject', 'message'])
                ->map(fn($v) => trim($v))
                ->all(),
        );

        $this->sent = true;
        $this->reset('subject', 'message', 'orderId');
    }
}; ?>

<div class="mx-auto w-full max-w-2xl px-4 pb-16 pt-8 sm:px-6">
  <h1 class="font-display text-2xl font-bold sm:text-[32px]">Contact et SAV</h1>
  <p class="mt-2 text-sm text-zinc-600">
    Une question, un problème avec une commande ? Écrivez-nous à
    <a href="mailto:{{ config('marketplace.support.email') }}"
      class="text-brand font-semibold hover:underline">{{ config('marketplace.support.email') }}</a>
    ou utilisez le formulaire ci-dessous. Nous répondons sous 48 heures ouvrées.
  </p>
  <p class="mt-2 text-sm text-zinc-600">
    Carte non reçue ou non conforme ? Le plus rapide est d'ouvrir un litige depuis la commande : le vendeur n'est
    pas payé tant qu'il n'est pas tranché.
  </p>

  @if ($sent)
    <div class="mt-6" role="status">
      <flux:callout variant="success" icon="check-circle"
        heading="Message envoyé : nous revenons vers vous rapidement." />
    </div>
  @endif

  <form wire:submit="send" class="mt-8 space-y-5">
    <div class="grid gap-5 sm:grid-cols-2">
      <flux:input wire:model="name" label="Nom" autocomplete="name" required />
      <flux:input wire:model="email" type="email" label="Email" autocomplete="email" required />
    </div>
    <flux:input wire:model="subject" label="Objet" required />

    @if ($this->orders->isNotEmpty())
      <flux:select wire:model="orderId" label="Commande concernée (facultatif)">
        <flux:select.option value="">Aucune</flux:select.option>
        @foreach ($this->orders as $order)
          <flux:select.option :value="$order->id">Commande n° {{ $order->id }} du
            {{ $order->paid_at->timezone('Europe/Paris')->format('d/m/Y') }}</flux:select.option>
        @endforeach
      </flux:select>
    @endif

    <flux:textarea wire:model="message" label="Message" rows="6" required />

    {{-- Champ piège anti-robots : invisible et ignoré des lecteurs d'écran --}}
    <div class="hidden" aria-hidden="true">
      <label for="website">Site web</label>
      <input id="website" type="text" wire:model="website" tabindex="-1" autocomplete="off">
    </div>

    <flux:button type="submit" variant="primary">Envoyer</flux:button>
  </form>
</div>
