<?php

namespace App\Actions\Disputes;

use App\Actions\Orders\RefundOrder;
use App\Actions\Orders\ReleaseFunds;
use App\Enums\DisputeDecision;
use App\Enums\DisputeStatus;
use App\Enums\ModerationAction;
use App\Models\Dispute;
use App\Models\ModerationLog;
use App\Models\User;
use App\Notifications\DisputeResolved;
use Illuminate\Support\Facades\DB;

/**
 * Le modérateur tranche un litige (RG-26) :
 * - remboursement intégral de l'acheteur, frais de protection compris (RefundOrder : en litige → remboursée) ;
 * - ou versement au vendeur (ReleaseFunds : en litige → terminée).
 * La décision est tracée : décision, justification, modérateur et date dans le litige, une ligne dans
 * l'historique de la commande et une dans le journal de modération.
 * Tout se fait dans une transaction, litige verrouillé : si Stripe échoue, rien n'est enregistré et le litige
 * reste ouvert. Le droit (DisputePolicy::resolve) est contrôlé avant l'appel.
 */
class ResolveDispute
{
    public function __construct(private RefundOrder $refund, private ReleaseFunds $release) {}

    /**
     * @return bool false si le litige était déjà tranché
     */
    public function handle(User $moderator, Dispute $dispute, DisputeDecision $decision, string $justification): bool
    {
        $resolved = DB::transaction(function () use ($moderator, $dispute, $decision, $justification) {
            $locked = Dispute::query()->lockForUpdate()->find($dispute->id);

            if ($locked === null || $locked->status !== DisputeStatus::Open) {
                return false;
            }

            $note = 'Litige tranché : '.mb_strtolower($decision->label());
            $done = $decision === DisputeDecision::RefundBuyer
                ? $this->refund->handle($locked->order, $moderator, $note)
                : $this->release->handle($locked->order, $moderator, $note);

            if (! $done) {
                return false;
            }

            $locked->forceFill([
                'status' => DisputeStatus::Resolved,
                'decision' => $decision,
                'justification' => $justification,
                'moderator_id' => $moderator->id,
                'resolved_at' => now(),
            ])->save();

            ModerationLog::record($moderator, ModerationAction::DisputeResolved, $locked, $decision->label().' — '.$justification);
            $dispute->setRawAttributes($locked->getAttributes(), true);

            return true;
        });

        if ($resolved) {
            $order = $dispute->order->load(['buyer', 'listings.seller']);
            $notification = new DisputeResolved($dispute);
            $order->buyer->notify($notification);
            $order->seller()?->notify($notification);
        }

        return $resolved;
    }
}
