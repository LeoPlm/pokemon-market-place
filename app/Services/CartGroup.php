<?php

namespace App\Services;

use App\Models\Checkout;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Les cartes du panier d'un même vendeur : une future commande, payée en une fois (RG-18).
 */
final readonly class CartGroup
{
    /**
     * @param  Collection<int, Listing>  $listings  toutes les cartes du vendeur dans le panier
     * @param  Collection<int, Listing>  $buyable  celles qui peuvent encore être achetées (ListingPolicy::buy)
     * @param  PriceQuote|null  $quote  prix de la commande pour les cartes achetables (null si aucune)
     * @param  Checkout|null  $pendingCheckout  paiement déjà lancé par l'acheteur pour ces cartes
     */
    public function __construct(
        public User $seller,
        public Collection $listings,
        public Collection $buyable,
        public ?PriceQuote $quote,
        public ?Checkout $pendingCheckout,
    ) {}

    public function canPay(): bool
    {
        return $this->quote !== null && $this->pendingCheckout === null;
    }
}
