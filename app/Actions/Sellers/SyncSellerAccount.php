<?php

namespace App\Actions\Sellers;

use App\Models\User;
use App\Services\StripeConnect;
use Stripe\Exception\ApiErrorException;

/**
 * Recopie l'état du compte Stripe du vendeur dans stripe_account_active, le champ que lit ListingPolicy::create.
 * Appelée au retour du formulaire Stripe, et plus tard par le webhook account.updated (tâche n° 22).
 */
class SyncSellerAccount
{
    public function __construct(private StripeConnect $stripe) {}

    /**
     * @throws ApiErrorException
     */
    public function handle(User $user): bool
    {
        if ($user->stripe_account_id === null) {
            return false;
        }

        $active = $this->stripe->isActive($user->stripe_account_id);

        $user->forceFill(['stripe_account_active' => $active])->save();

        return $active;
    }
}
