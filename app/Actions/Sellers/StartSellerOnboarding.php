<?php

namespace App\Actions\Sellers;

use App\Models\User;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Stripe\Exception\ApiErrorException;

/**
 * Activer son compte vendeur : crée le compte Stripe au premier passage, puis renvoie l'adresse du formulaire d'inscription de Stripe
 */
class StartSellerOnboarding
{
    public function __construct(private StripeConnect $stripe) {}

    /**
     * @throws ApiErrorException
     */
    public function handle(User $user): string
    {
        // Compte actif, hors équipe sinon 403
        Gate::forUser($user)->authorize('become-seller');

        $accountId = DB::transaction(function () use ($user) {
            // Verrou sur la ligne : deux clics simultanés ne créent pas deux comptes Stripe
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($locked->stripe_account_id === null) {
                // stripe_account_id n'est pas dans $fillable : forceFill, appelé seulement ici
                $locked->forceFill(['stripe_account_id' => $this->stripe->createAccount($locked)])->save();
            }

            return $locked->stripe_account_id;
        });

        return $this->stripe->onboardingUrl($accountId);
    }
}
