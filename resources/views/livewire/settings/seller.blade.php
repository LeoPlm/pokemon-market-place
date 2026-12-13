<?php

use App\Actions\Sellers\StartSellerOnboarding;
use App\Actions\Sellers\SyncSellerAccount;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Livewire\Volt\Component;
use Stripe\Exception\ApiErrorException;

/*
 * Compte vendeur (RG-02, tâche n° 20) : pour publier, il faut un compte Stripe Connect activé,
 * qui recevra l'argent des ventes. L'inscription se fait sur le formulaire hébergé par Stripe.
 */
new class extends Component {
    public ?string $stripeError = null;

    /**
     * Inscription commencée mais pas encore active : on relit l'état chez Stripe à chaque affichage.
     * Stripe vérifie l'identité quelques secondes, parfois minutes, après le formulaire : au retour, le compte
     * peut encore être « en vérification ». Recharger la page suffit alors à voir l'activation.
     * Un compte actif ou sans compte Stripe ne déclenche aucun appel. Le webhook account.updated (tâche n° 22)
     * fera la même mise à jour sans attendre que le vendeur revienne sur la page.
     */
    public function mount(SyncSellerAccount $sync): void
    {
        $user = $this->user();

        if ($user->stripe_account_id !== null && !$user->stripe_account_active && Gate::forUser($user)->allows('become-seller')) {
            try {
                $sync->handle($user);
            } catch (ApiErrorException) {
                // Stripe injoignable : la page s'affiche quand même, avec l'état connu
            }
        }
    }

    /**
     * « Activer mon compte vendeur » ou « Reprendre mon inscription » : part vers le formulaire Stripe.
     */
    public function startOnboarding(StartSellerOnboarding $start): void
    {
        try {
            // Pas de wire:navigate : c'est une adresse externe (connect.stripe.com)
            $this->redirect($start->handle($this->user()));
        } catch (ApiErrorException) {
            $this->stripeError = 'Stripe est momentanément indisponible. Réessayez dans quelques minutes.';
        }
    }

    /**
     * Où en est le vendeur : actif, inscription commencée, pas commencée, ou pas autorisé.
     */
    public function state(): string
    {
        $user = $this->user();

        return match (true) {
            $user->stripe_account_active && Gate::forUser($user)->allows('become-seller') => 'active',
            Gate::forUser($user)->denies('become-seller') => 'unavailable',
            $user->stripe_account_id !== null => 'pending',
            default => 'none',
        };
    }

    private function user(): User
    {
        /** @var User */
        return Auth::user();
    }
}; ?>

<section class="w-full">
  @include('partials.settings-heading')

  <x-settings.layout heading="Compte vendeur"
    subheading="Pour vendre, activez votre compte auprès de Stripe, notre prestataire de paiement">
    <div class="space-y-6">
      @if (session('status'))
        <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
      @endif

      @if ($stripeError ?? session('error'))
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$stripeError ?? session('error')" />
      @endif

      @switch($this->state())
        @case('active')
          <div class="flex items-center gap-3">
            <flux:badge color="green" icon="check-badge">Compte vendeur activé</flux:badge>
          </div>
          <flux:text>
            Vous pouvez publier des annonces. Après chaque vente, l'argent est conservé par la plateforme jusqu'à ce que
            l'acheteur confirme la réception, puis versé sur votre compte Stripe.
          </flux:text>
          <flux:button variant="primary" icon="plus" :href="route('listings.create')" wire:navigate>
            Vendre une carte
          </flux:button>
        @break

        @case('pending')
          <flux:badge color="amber" icon="clock">Inscription à terminer</flux:badge>
          <flux:text>
            Votre inscription chez Stripe n'est pas terminée, ou Stripe vérifie encore vos informations : dans ce
            cas, rechargez cette page dans quelques instants.
            Reprenez-la là où vous l'avez laissée.
          </flux:text>
          <flux:button variant="primary" wire:click="startOnboarding" icon-trailing="arrow-top-right-on-square">
            Reprendre mon inscription
          </flux:button>
        @break

        @case('none')
          <flux:text>Stripe vous demandera, sur son propre site sécurisé :</flux:text>
          <ul class="list-disc space-y-1 ps-5 text-sm text-zinc-600">
            <li>votre identité (vous vendez en tant que particulier) ;</li>
            <li>l'IBAN sur lequel recevoir l'argent de vos ventes.</li>
          </ul>
          <flux:text>
            Ces informations ne passent jamais par notre site. Vous recevez 100 % du prix de vos cartes, plus les frais de
            port.
          </flux:text>
          <flux:button variant="primary" wire:click="startOnboarding" icon-trailing="arrow-top-right-on-square">
            Activer mon compte vendeur
          </flux:button>
        @break

        @default
          <flux:callout variant="warning" icon="information-circle" heading="La vente n'est pas disponible pour ce compte."
            text="Un compte suspendu, ou un compte de l'équipe de modération, ne peut pas vendre." />
      @endswitch
    </div>
  </x-settings.layout>
</section>
