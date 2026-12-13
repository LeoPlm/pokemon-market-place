<?php

namespace App\Actions\Disputes;

use App\Enums\DisputeReason;
use App\Enums\DisputeStatus;
use App\Enums\OrderStatus;
use App\Models\Dispute;
use App\Models\DisputePhoto;
use App\Models\Order;
use App\Models\User;
use App\Notifications\DisputeOpened;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * L'acheteur ouvre un litige (RG-25, US-08) : carte non reçue ou non conforme, entre l'expédition et la
 * confirmation de réception. La commande passe « en litige » (machine à états) :
 * - les fonds restent gelés : ni la confirmation par l'acheteur, ni la confirmation automatique à J+7
 *   (qui ne vise que les commandes « expédiées ») ne peuvent plus payer le vendeur ;
 * - seul un modérateur pourra trancher (ResolveDispute, RG-26).
 * Le droit (DisputePolicy::create) et la validation des champs sont faits avant l'appel.
 */
class OpenDispute
{
    /**
     * @param  list<UploadedFile>  $photos
     */
    public function handle(User $buyer, Order $order, DisputeReason $reason, string $description, array $photos = []): Dispute
    {
        $paths = [];

        try {
            $dispute = DB::transaction(function () use ($buyer, $order, $reason, $description, $photos, &$paths) {
                $order->transitionTo(OrderStatus::Disputed, $buyer, 'Litige ouvert : '.mb_strtolower($reason->label()));

                $dispute = new Dispute(['reason' => $reason, 'description' => $description]);
                $dispute->forceFill(['order_id' => $order->id, 'status' => DisputeStatus::Open])->save();

                foreach ($photos as $photo) {
                    // Disque privé, nom de fichier généré : jamais le nom envoyé par le navigateur
                    $paths[] = $path = $photo->store('disputes/'.$dispute->id, 'local');
                    $record = new DisputePhoto;
                    $record->forceFill(['dispute_id' => $dispute->id, 'path' => $path])->save();
                }

                return $dispute;
            });
        } catch (\Throwable $e) {
            // Transaction annulée : on ne garde pas de fichiers orphelins
            foreach ($paths as $path) {
                Storage::disk('local')->delete($path);
            }

            throw $e;
        }

        $order->load('listings.seller');
        $order->seller()?->notify(new DisputeOpened($dispute));

        return $dispute;
    }
}
