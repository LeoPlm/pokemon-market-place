<?php

namespace App\Policies;

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\User;

/**
 * Droits sur une annonce (section 4 d'AGENT.md, RG-02).
 */
class ListingPolicy
{
    /**
     * Voir une annonce : tout le monde, même un visiteur (?User = utilisateur facultatif).
     * Une annonce masquée par la modération ou retirée n'est visible que de son vendeur et de l'équipe.
     */
    public function view(?User $user, Listing $listing): bool
    {
        if (! in_array($listing->status, [ListingStatus::Hidden, ListingStatus::Withdrawn], true)) {
            return true;
        }

        return $user !== null && ($this->isSeller($user, $listing) || $user->canModerate());
    }

    /**
     * Publier : compte actif hors équipe, et compte vendeur Stripe activé (RG-02).
     */
    public function create(User $user): bool
    {
        return $user->canTrade() && $user->stripe_account_active;
    }

    /**
     * Modifier : son annonce uniquement, tant qu'elle est disponible (ni réservée, ni vendue, ni masquée).
     */
    public function update(User $user, Listing $listing): bool
    {
        return $this->isSeller($user, $listing)
            && $user->isActive()
            && $listing->status === ListingStatus::Available;
    }

    /**
     * Retirer de la vente : son annonce disponible. Permis même suspendu (retirer ne crée aucune activité).
     */
    public function withdraw(User $user, Listing $listing): bool
    {
        return $this->isSeller($user, $listing) && $listing->status === ListingStatus::Available;
    }

    /**
     * Remettre en vente une annonce retirée : c'est publier à nouveau, donc les mêmes conditions
     * que create (compte actif, compte vendeur Stripe activé : RG-02), sur sa propre annonce.
     */
    public function republish(User $user, Listing $listing): bool
    {
        return $this->isSeller($user, $listing)
            && $this->create($user)
            && $listing->status === ListingStatus::Withdrawn;
    }

    /**
     * Acheter : compte actif hors équipe, annonce disponible, et jamais sa propre annonce.
     */
    public function buy(User $user, Listing $listing): bool
    {
        return $user->canTrade()
            && ! $this->isSeller($user, $listing)
            && $listing->status === ListingStatus::Available;
    }

    /**
     * Masquer (modération) : une annonce en vente. Une annonce vendue fait partie de l'historique.
     * Pas pendant un paiement (réservée, 30 minutes au plus) : si l'acheteur paie, la vente doit pouvoir aboutir
     * (le webhook passe l'annonce de « réservée » à « vendue »). Le modérateur réessaie après.
     */
    public function hide(User $user, Listing $listing): bool
    {
        return $user->canModerate() && $listing->status === ListingStatus::Available;
    }

    public function unhide(User $user, Listing $listing): bool
    {
        return $user->canModerate() && $listing->status === ListingStatus::Hidden;
    }

    /**
     * is() d'Eloquent compare les clés (seller_id et id) sans requête.
     */
    private function isSeller(User $user, Listing $listing): bool
    {
        return $listing->seller()->is($user);
    }
}
