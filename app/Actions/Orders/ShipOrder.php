<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\OrderShipped;
use Illuminate\Support\Facades\DB;

/**
 * Le vendeur expédie la commande et saisit le numéro de suivi (RG-21) : payée → expédiée.
 * Le droit (OrderPolicy::ship) est contrôlé avant l'appel ; la machine à états refuse tout autre statut de départ.
 */
class ShipOrder
{
    public function handle(Order $order, User $seller, string $trackingNumber): void
    {
        DB::transaction(function () use ($order, $seller, $trackingNumber) {
            $order->transitionTo(OrderStatus::Shipped, $seller, null, [
                'tracking_number' => $trackingNumber,
                'shipped_at' => now(),
            ]);
        });

        $order->buyer->notify(new OrderShipped($order));
    }
}
