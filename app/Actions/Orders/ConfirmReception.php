<?php

namespace App\Actions\Orders;

use App\Models\Order;
use App\Models\User;

/**
 * Réception confirmée (RG-23) : par l'acheteur ($buyer), ou automatiquement 7 jours après l'expédition
 * ($buyer nul, tâche planifiée orders:auto-confirm). Les fonds sont alors versés au vendeur (RG-24).
 * Une commande en litige n'est plus « expédiée » : la machine à états refuse sa confirmation (RG-25).
 */
class ConfirmReception
{
    public function __construct(private ReleaseFunds $releaseFunds) {}

    public function handle(Order $order, ?User $buyer = null): bool
    {
        $note = $buyer === null ? 'Réception confirmée automatiquement' : 'Réception confirmée par l\'acheteur';

        return $this->releaseFunds->handle($order, $buyer, $note, ['received_at' => now()]);
    }
}
