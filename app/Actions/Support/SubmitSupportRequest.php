<?php

namespace App\Actions\Support;

use App\Models\Order;
use App\Models\SupportRequest;
use App\Models\User;
use App\Notifications\SupportRequestReceived;
use Illuminate\Support\Facades\Notification;

/**
 * Enregistre une réclamation envoyée au SAV (RG-27) et la transmet par email à l'adresse du SAV.
 * La validation (et le contrôle que la commande appartient bien à l'utilisateur) est faite avant l'appel.
 *
 * @param  array{name: string, email: string, subject: string, message: string}  $data
 */
class SubmitSupportRequest
{
    /**
     * @param  array{name: string, email: string, subject: string, message: string}  $data
     */
    public function handle(?User $user, ?Order $order, array $data): SupportRequest
    {
        $request = new SupportRequest($data);
        $request->forceFill(['user_id' => $user?->id, 'order_id' => $order?->id, 'status' => 'open'])->save();

        Notification::route('mail', (string) config('marketplace.support.email'))
            ->notify(new SupportRequestReceived($request));

        return $request;
    }
}
