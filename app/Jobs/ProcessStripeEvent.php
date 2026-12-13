<?php

namespace App\Jobs;

use App\Actions\Checkout\CompleteCheckout;
use App\Actions\Checkout\ReleaseCheckout;
use App\Actions\Sellers\SyncSellerAccount;
use App\Models\Checkout;
use App\Models\StripeEvent;
use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Traite un événement Stripe reçu par le webhook (tâche n° 22), en arrière-plan (queue).
 * Si le traitement échoue, Laravel peut le relancer : chaque action appelée ici est idempotente.
 */
class ProcessStripeEvent implements ShouldQueue
{
    use Queueable;

    /**
     * @param  array<string, mixed>  $object  l'objet Stripe concerné (data.object de l'événement)
     */
    public function __construct(
        public string $eventId,
        public string $type,
        public array $object,
    ) {}

    /**
     * Laravel injecte les actions dans handle() (pas dans le constructeur : le job est sérialisé dans la queue).
     */
    public function handle(CompleteCheckout $complete, ReleaseCheckout $release, SyncSellerAccount $sync): void
    {
        match ($this->type) {
            // Paiement terminé (RG-20). « paid » : l'argent est bien encaissé
            'checkout.session.completed' => ($this->object['payment_status'] ?? null) === 'paid'
                ? $complete->handle((string) $this->object['id'], $this->object['payment_intent'] ?? null)
                : null,

            // Page de paiement expirée sans paiement : les annonces redeviennent disponibles (RG-19)
            'checkout.session.expired' => $this->releaseCheckout($release),

            // L'état d'un compte vendeur a changé chez Stripe : on le relit (RG-02)
            'account.updated' => $this->syncSeller($sync),

            // Les autres événements ne nous concernent pas
            default => null,
        };

        StripeEvent::markProcessed($this->eventId);
    }

    private function releaseCheckout(ReleaseCheckout $release): void
    {
        $checkout = Checkout::query()->where('stripe_checkout_session_id', $this->object['id'])->first();

        if ($checkout !== null) {
            $release->handle($checkout); // ne fait rien si le paiement n'est plus en cours
        }
    }

    private function syncSeller(SyncSellerAccount $sync): void
    {
        $seller = User::query()->where('stripe_account_id', $this->object['id'])->first();

        if ($seller !== null) {
            $sync->handle($seller);
        }
    }
}
