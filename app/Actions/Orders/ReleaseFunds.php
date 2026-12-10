<?php

namespace App\Actions\Orders;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Notifications\FundsReleased;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Fin du séquestre en faveur du vendeur (RG-24) : la commande passe « terminée » et le vendeur reçoit
 * prix des cartes + port (RG-17) par un transfert Stripe. Appelée par :
 * - ConfirmReception (l'acheteur confirme, ou la confirmation automatique à J+7, RG-23) ;
 * - la décision d'un modérateur en faveur du vendeur sur un litige (RG-26).
 *
 * Le transfert Stripe est fait SOUS VERROU, dans la transaction : si Stripe échoue, la commande reste
 * dans son statut et l'action pourra être relancée (la clé d'idempotence Stripe empêche un double versement).
 * Idempotente : sur une commande déjà terminée ou remboursée, elle ne fait rien et renvoie false.
 */
class ReleaseFunds
{
    public function __construct(private StripeConnect $stripe) {}

    /**
     * @param  User|null  $by  auteur de la décision, nul pour une action automatique
     * @param  array<string, mixed>  $extra  attributs écrits avec la transition (ex. received_at)
     */
    public function handle(Order $order, ?User $by, ?string $note = null, array $extra = []): bool
    {
        $released = DB::transaction(function () use ($order, $by, $note, $extra) {
            $locked = Order::query()->lockForUpdate()->find($order->id);

            if ($locked === null || ! $locked->status->canTransitionTo(OrderStatus::Completed)) {
                return false;
            }

            $seller = $locked->seller() ?? throw new RuntimeException("Commande {$locked->id} sans vendeur.");
            $transferId = $this->stripe->transferToSeller($locked, $seller);

            $locked->transitionTo(OrderStatus::Completed, $by, $note, [
                ...$extra,
                'stripe_transfer_id' => $transferId,
                'closed_at' => now(),
            ]);

            $order->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($released) {
            $order->seller()?->notify(new FundsReleased($order));
        }

        return $released;
    }
}
