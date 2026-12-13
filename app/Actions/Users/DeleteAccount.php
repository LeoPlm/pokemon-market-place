<?php

namespace App\Actions\Users;

use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Checkout;
use App\Models\Order;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Supprime un compte (RG-03, US-27, RGPD). La ligne reste en base, ANONYMISÉE : commandes, avis et commentaires
 * pointent dessus, et l'historique des commandes doit être conservé. Plus rien n'y identifie la personne, et plus
 * personne ne peut s'y connecter (adresse invalide, mot de passe aléatoire, sessions et jetons supprimés).
 * Refusé tant qu'une commande ou un paiement est en cours, comme acheteur ou comme vendeur.
 */
class DeleteAccount
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user) {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($reason = $this->blockedBecause($locked)) {
                throw ValidationException::withMessages(['password' => $reason]);
            }

            // Ses annonces en vente quittent le site (machine à états : disponible → retirée)
            $locked->listings()->where('status', ListingStatus::Available)->get()
                ->each(fn ($listing) => $listing->transitionTo(ListingStatus::Withdrawn));

            $locked->tokens()->delete();
            $locked->notifications()->delete();
            DB::table('sessions')->where('user_id', $locked->id)->delete();
            DB::table('password_reset_tokens')->where('email', $locked->email)->delete();

            $locked->forceFill([
                'username' => 'supprime_'.Str::lower(Str::random(10)), // 19 caractères : respecte RG-01
                'first_name' => null,
                'last_name' => null,
                'email' => Str::uuid().'@'.User::ANONYMIZED_DOMAIN,
                'email_verified_at' => null,
                'password' => Hash::make(Str::random(40)),
                'address' => null,
                'postal_code' => null,
                'city' => null,
                'country' => null,
                'stripe_account_id' => null,
                'stripe_account_active' => false,
                'remember_token' => null,
            ])->save();
        });
    }

    /**
     * Pourquoi le compte ne peut pas être supprimé maintenant, nul s'il peut l'être.
     */
    public function blockedBecause(User $user): ?string
    {
        if ($user->isStaff()) {
            return 'Un membre de l\'équipe ne peut pas supprimer son compte : demandez d\'abord à un administrateur de retirer votre rôle.';
        }

        $openOrder = Order::query()
            ->whereIn('status', OrderStatus::open())
            ->where(fn ($query) => $query->where('buyer_id', $user->id)
                ->orWhereHas('listings', fn ($listings) => $listings->where('seller_id', $user->id)))
            ->exists();

        $openPayment = Checkout::query()->where('buyer_id', $user->id)->where('status', CheckoutStatus::Pending)->exists()
            || $user->listings()->where('status', ListingStatus::Reserved)->exists();

        return $openOrder || $openPayment
            ? 'Vous avez une commande ou un paiement en cours : attendez qu\'il soit terminé pour supprimer votre compte.'
            : null;
    }
}
