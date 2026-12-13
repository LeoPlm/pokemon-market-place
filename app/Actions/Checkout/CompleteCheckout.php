<?php

namespace App\Actions\Checkout;

use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Checkout;
use App\Models\Order;
use App\Notifications\CardsSold;
use App\Notifications\OrderConfirmed;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\DB;

/**
 * Paiement validé par Stripe (webhook checkout.session.completed, RG-20) : la commande naît.
 * - la commande recopie les montants et l'adresse figés au clic sur « Payer » (RG-16) ;
 * - ses annonces passent de « réservée » à « vendue » (machine à états) ;
 * - l'acheteur reçoit sa confirmation, le vendeur est prévenu de la vente.
 * Idempotente : appelée deux fois pour le même paiement, elle ne crée qu'une commande.
 * Un paiement arrivé après l'expiration de sa réservation est remboursé (tâche n° 23).
 */
class CompleteCheckout
{
    public function __construct(private StripeConnect $stripe) {}

    /**
     * @return Order|null la commande créée, ou null si ce paiement n'est plus à traiter
     */
    public function handle(string $sessionId, ?string $paymentIntentId): ?Order
    {
        $order = DB::transaction(function () use ($sessionId, $paymentIntentId) {
            // Verrou : si deux événements arrivent en même temps, le second attend ici,
            // puis voit le paiement déjà « payé » et s'arrête
            $checkout = Checkout::query()
                ->where('stripe_checkout_session_id', $sessionId)
                ->lockForUpdate()
                ->first();

            // Paiement inconnu ou déjà traité (paid) : rien à faire
            if ($checkout === null || ! $checkout->isPending()) {
                // Paiement arrivé APRÈS la libération de sa réservation (expired) : les cartes ont pu être revendues,
                // la commande ne peut pas naître. L'acheteur est remboursé (une seule fois : clé d'idempotence)
                if ($checkout?->status === CheckoutStatus::Expired && $paymentIntentId !== null) {
                    $this->stripe->refundPayment($paymentIntentId, 'refund-late-'.$checkout->id, ['checkout_id' => (string) $checkout->id]);
                }

                return null;
            }

            // Pas de $fillable sur Order : forceFill, appelé uniquement par le code métier
            $order = new Order;
            $order->forceFill([
                'buyer_id' => $checkout->buyer_id,
                'status' => OrderStatus::Paid,
                'paid_at' => now(),
                'stripe_payment_intent_id' => $paymentIntentId,

                // Montants recopiés, jamais recalculés (RG-16)
                'subtotal' => $checkout->subtotal,
                'shipping_fee' => $checkout->shipping_fee,
                'protection_fee' => $checkout->protection_fee,
                'total' => $checkout->total,

                // Adresse de livraison recopiée
                'shipping_first_name' => $checkout->shipping_first_name,
                'shipping_last_name' => $checkout->shipping_last_name,
                'shipping_address' => $checkout->shipping_address,
                'shipping_postal_code' => $checkout->shipping_postal_code,
                'shipping_city' => $checkout->shipping_city,
                'shipping_country' => $checkout->shipping_country,
            ])->save();
            $order->recordStatus(null, OrderStatus::Paid); // naissance de la commande, dans l'historique

            // Réservée → vendue, par la machine à états. L'annonce quitte le paiement et rejoint la commande
            foreach ($checkout->listings()->lockForUpdate()->get() as $listing) {
                $listing->transitionTo(ListingStatus::Sold);
                $listing->forceFill(['order_id' => $order->id, 'checkout_id' => null])->save();
            }

            $checkout->forceFill(['status' => CheckoutStatus::Paid, 'order_id' => $order->id])->save();

            return $order;
        });

        // Emails envoyés APRÈS la transaction : jamais d'email pour une commande annulée par un rollback
        if ($order !== null) {
            $order->load(['buyer', 'listings.card.set', 'listings.seller']);

            $order->buyer->notify(new OrderConfirmed($order));
            $order->listings->first()?->seller->notify(new CardsSold($order)); // un seul vendeur par commande (RG-18)
        }

        return $order;
    }
}
