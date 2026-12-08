<?php

namespace App\Actions\Checkout;

use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Models\Checkout;
use App\Models\Listing;
use Illuminate\Support\Facades\DB;

/**
 * Paiement abandonné, annulé ou expiré : ses annonces redeviennent disponibles (RG-19, réservée → disponible).
 * Ne fait rien si le paiement n'est plus en cours (déjà payé ou déjà libéré) : on peut l'appeler sans risque
 * depuis la page d'annulation, la tâche planifiée et, plus tard, le webhook checkout.session.expired.
 */
class ReleaseCheckout
{
    /**
     * @return bool true si la réservation vient d'être libérée
     */
    public function handle(Checkout $checkout): bool
    {
        return DB::transaction(function () use ($checkout) {
            // Verrou : la libération et la validation du paiement par le webhook ne peuvent pas se croiser
            $locked = Checkout::query()->lockForUpdate()->find($checkout->id);

            if ($locked === null || ! $locked->isPending()) {
                return false;
            }

            $locked->listings()->lockForUpdate()->get()->each(function (Listing $listing) {
                // Une annonce masquée par la modération pendant le paiement reste masquée
                if ($listing->status === ListingStatus::Reserved) {
                    $listing->transitionTo(ListingStatus::Available);
                }

                $listing->forceFill(['checkout_id' => null])->save();
            });

            $locked->forceFill(['status' => CheckoutStatus::Expired])->save();
            $checkout->setRawAttributes($locked->getAttributes(), true);

            return true;
        });
    }
}
