<?php

namespace App\Actions\Checkout;

use App\Models\Checkout;
use App\Models\User;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\Gate;
use Stripe\Exception\ApiErrorException;

/**
 * L'acheteur renonce à payer (bouton retour de la page Stripe, ou « Annuler le paiement » dans le panier) :
 * la page Stripe est fermée, puis les annonces sont libérées sans attendre la fin des 30 minutes.
 */
class CancelCheckout
{
    public function __construct(
        private StripeConnect $stripe,
        private ReleaseCheckout $release,
    ) {}

    /**
     * @return bool true si les annonces ont été libérées
     */
    public function handle(User $buyer, Checkout $checkout): bool
    {
        Gate::forUser($buyer)->authorize('cancel', $checkout);

        if ($checkout->stripe_checkout_session_id !== null) {
            try {
                // Fermer la page Stripe d'abord : sinon l'acheteur pourrait encore payer des cartes déjà libérées
                if (! $this->stripe->expireCheckoutSession($checkout->stripe_checkout_session_id)) {
                    return false; // Déjà payé : le webhook va créer la commande, on ne touche à rien
                }
            } catch (ApiErrorException) {
                return false; // Stripe injoignable : la tâche planifiée libérera les cartes à l'expiration
            }
        }

        return $this->release->handle($checkout);
    }
}
