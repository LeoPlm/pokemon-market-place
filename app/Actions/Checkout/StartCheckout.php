<?php

namespace App\Actions\Checkout;

use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Models\Checkout;
use App\Models\Listing;
use App\Models\User;
use App\Services\OrderPricing;
use App\Services\StripeConnect;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Stripe\Exception\ApiErrorException;
use Throwable;

/**
 * Passer au paiement d'une commande (tâche n° 21, US-05) :
 * 1. vérifier, sous verrou, que chaque carte peut encore être achetée par cet acheteur ;
 * 2. figer les montants (RG-16) et l'adresse dans un paiement, et réserver les annonces 30 minutes (RG-19) ;
 * 3. créer la page de paiement Stripe Checkout.
 * La commande, elle, ne sera créée que par le webhook Stripe, une fois le paiement validé (RG-20, tâche n° 22).
 */
class StartCheckout
{
    public function __construct(
        private OrderPricing $pricing,
        private StripeConnect $stripe,
        private ReleaseCheckout $release,
    ) {}

    /**
     * @param  iterable<int>  $listingIds  les seules données venant du navigateur : des identifiants d'annonces
     * @param  array{first_name: string, last_name: string, address: string, postal_code: string, city: string, country: string}  $address  déjà validée
     *
     * @throws ValidationException une carte ne peut pas être achetée (message pour l'acheteur, clé « cart »)
     * @throws ApiErrorException Stripe est indisponible (les annonces ont alors été libérées)
     */
    public function handle(User $buyer, iterable $listingIds, array $address): Checkout
    {
        $ids = collect($listingIds)->map(fn ($id) => (int) $id)->unique()->values();

        if ($ids->isEmpty()) {
            throw $this->refuse('Votre commande ne contient aucune carte.');
        }

        $checkout = DB::transaction(function () use ($buyer, $ids, $address) {
            // Verrou sur les annonces jusqu'à la fin de la transaction : si deux acheteurs paient la même carte au
            // même instant, le second attend ici, puis la voit « réservée » et il est refusé. Pas de double vente.
            $listings = Listing::query()->whereKey($ids)->with('card.set')->lockForUpdate()->get();

            $this->ensureBuyable($buyer, $ids, $listings);

            $quote = $this->pricing->quote($listings);

            $checkout = new Checkout;
            $checkout->forceFill([
                'buyer_id' => $buyer->id,
                'status' => CheckoutStatus::Pending,
                'subtotal' => $quote->subtotal,
                'shipping_method' => $quote->shippingMethod,
                'shipping_fee' => $quote->shippingFee,
                'protection_fee' => $quote->protectionFee,
                'total' => $quote->total(),
                'shipping_first_name' => $address['first_name'],
                'shipping_last_name' => $address['last_name'],
                'shipping_address' => $address['address'],
                'shipping_postal_code' => $address['postal_code'],
                'shipping_city' => $address['city'],
                'shipping_country' => $address['country'],
                'expires_at' => $this->expiresAt(),
            ])->save();

            // RG-19 : disponible → réservée, par la machine à états
            foreach ($listings as $listing) {
                $listing->transitionTo(ListingStatus::Reserved);
                $listing->forceFill(['checkout_id' => $checkout->id])->save();
            }

            return $checkout->setRelation('listings', $listings)->setRelation('buyer', $buyer);
        });

        // Stripe est appelé après la transaction : on ne garde pas les annonces verrouillées pendant un appel réseau
        try {
            $expiresAt = $this->expiresAt();
            $session = $this->stripe->createCheckoutSession($checkout, $expiresAt);

            $checkout->forceFill([
                'stripe_checkout_session_id' => $session['id'],
                'stripe_checkout_url' => $session['url'],
                'expires_at' => $expiresAt,
            ])->save();
        } catch (Throwable $e) {
            // Pas de page de paiement : les cartes redeviennent disponibles tout de suite
            $this->release->handle($checkout);

            throw $e;
        }

        return $checkout;
    }

    /**
     * Toutes les règles d'achat sont revérifiées ici, sur les annonces verrouillées : le panier a pu changer
     * depuis son affichage (carte vendue, réservée, retirée, prix modifié).
     *
     * @param  Collection<int, int>  $ids
     * @param  Collection<int, Listing>  $listings
     */
    private function ensureBuyable(User $buyer, Collection $ids, Collection $listings): void
    {
        if ($listings->count() !== $ids->count()) {
            throw $this->refuse('Une carte de votre panier n\'existe plus. Retirez-la pour continuer.');
        }

        // RG-18 : une commande ne regroupe que les annonces d'un même vendeur
        if ($listings->pluck('seller_id')->unique()->count() > 1) {
            throw $this->refuse('Une commande ne regroupe que les cartes d\'un même vendeur.');
        }

        foreach ($listings as $listing) {
            if (Gate::forUser($buyer)->allows('buy', $listing)) {
                continue;
            }

            $title = $listing->card->title();

            throw $this->refuse(match (true) {
                $listing->seller_id === $buyer->id => 'Vous ne pouvez pas acheter votre propre annonce.',
                $listing->status === ListingStatus::Reserved => "« {$title} » est en cours d'achat par un autre membre.",
                $listing->status !== ListingStatus::Available => "« {$title} » n'est plus disponible.",
                default => 'Votre compte ne permet pas d\'acheter pour le moment.',
            });
        }
    }

    /**
     * Fin de la réservation (RG-19). Une minute de marge : Stripe refuse une page de paiement qui expire
     * moins de 30 minutes après sa création, et son horloge peut avancer de quelques secondes sur la nôtre.
     */
    private function expiresAt(): Carbon
    {
        return now()->addMinutes((int) config('marketplace.checkout.reservation_minutes') + 1);
    }

    private function refuse(string $message): ValidationException
    {
        return ValidationException::withMessages(['cart' => $message]);
    }
}
