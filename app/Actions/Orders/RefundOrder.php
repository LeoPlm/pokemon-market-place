<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderRefunded;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\DB;

/**
 * Fin du séquestre en faveur de l'acheteur : remboursement intégral, frais de protection compris. Appelée par :
 * - le vendeur qui annule avant l'expédition (RG-22) ;
 * - la tâche planifiée orders:cancel-unshipped, quand le délai d'expédition de 5 jours est dépassé (RG-21) ;
 * - la décision d'un modérateur en faveur de l'acheteur sur un litige (RG-26).
 *
 * Même principe que ReleaseFunds : appel à Stripe sous verrou, idempotent (false si déjà traitée).
 * Les annonces restent « vendues » (état final du cycle de vie) : le vendeur peut republier sa carte.
 */
class RefundOrder
{
    public function __construct(private StripeConnect $stripe) {}

    /**
     * @param  User|null  $by  auteur de la décision, nul pour une action automatique
     */
    public function handle(Order $order, ?User $by, string $reason): bool
    {
        $refunded = DB::transaction(function () use ($order, $by, $reason) {
            $locked = Order::query()->lockForUpdate()->find($order->id);

            if ($locked === null || ! $locked->status->canTransitionTo(OrderStatus::Refunded)) {
                return false;
            }

            $refundId = $this->stripe->refundOrder($locked);

            $locked->transitionTo(OrderStatus::Refunded, $by, $reason, [
                'stripe_refund_id' => $refundId,
                'closed_at' => now(),
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($refunded) {
            $notification = new OrderRefunded($order, $reason);
            $order->buyer->notify($notification);
            $order->seller()?->notify($notification);
        }

        return $refunded;
    }
}
