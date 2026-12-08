<?php

namespace App\Services;

use App\Enums\ListingStatus;
use App\Models\Checkout;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Panier de l'acheteur, stocké en session (RG-18) : uniquement des identifiants d'annonces.
 * Les prix et les statuts sont toujours relus en base à l'affichage et au paiement, jamais gardés en session :
 * un prix modifié, une annonce vendue ou réservée entre-temps se voient immédiatement.
 */
class Cart
{
    private const KEY = 'cart.listings';

    /**
     * @return list<int>
     */
    public function ids(): array
    {
        $ids = session()->get(self::KEY, []);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    public function count(): int
    {
        return count($this->ids());
    }

    public function contains(Listing|int $listing): bool
    {
        return in_array($listing instanceof Listing ? $listing->id : $listing, $this->ids(), true);
    }

    /**
     * Le droit d'acheter (ListingPolicy::buy) est vérifié par l'appelant, puis de nouveau au paiement.
     */
    public function add(Listing $listing): void
    {
        if (! $this->contains($listing)) {
            session()->put(self::KEY, [...$this->ids(), $listing->id]);
        }
    }

    /**
     * @param  int|iterable<int>  $ids
     */
    public function remove(int|iterable $ids): void
    {
        $remove = is_int($ids) ? [$ids] : [...$ids];

        session()->put(self::KEY, array_values(array_diff($this->ids(), $remove)));
    }

    /**
     * Le contenu du panier, regroupé par vendeur : une commande, donc un paiement, par vendeur (RG-18).
     * Les identifiants d'annonces supprimées entre-temps sont retirés du panier au passage.
     *
     * @return Collection<int, CartGroup> indexée par l'id du vendeur
     */
    public function groups(User $buyer, OrderPricing $pricing): Collection
    {
        $ids = $this->ids();

        $listings = Listing::query()
            ->whereKey($ids)
            ->with(['card.set', 'seller', 'checkout', 'photos' => fn ($photos) => $photos->where('position', 1)])
            ->get()
            ->sortBy(fn (Listing $listing) => array_search($listing->id, $ids, true));

        if ($listings->count() !== count($ids)) {
            $this->remove(array_diff($ids, $listings->modelKeys()));
        }

        return $listings
            ->groupBy('seller_id')
            ->map(function (Collection $sellerListings) use ($buyer, $pricing) {
                /** @var Collection<int, Listing> $sellerListings */
                $buyable = $sellerListings->filter(fn (Listing $listing) => $buyer->can('buy', $listing))->values();

                return new CartGroup(
                    seller: $sellerListings->first()->seller,
                    listings: $sellerListings->values(),
                    buyable: $buyable,
                    quote: $buyable->isEmpty() ? null : $pricing->quote($buyable),
                    pendingCheckout: $this->pendingCheckoutOf($buyer, $sellerListings),
                );
            });
    }

    /**
     * Paiement déjà lancé par cet acheteur pour ces annonces (il est revenu de Stripe sans payer ni annuler) :
     * le panier propose de le reprendre ou de l'annuler, au lieu d'afficher les cartes comme indisponibles.
     *
     * @param  Collection<int, Listing>  $listings
     */
    private function pendingCheckoutOf(User $buyer, Collection $listings): ?Checkout
    {
        return $listings
            ->filter(fn (Listing $listing) => $listing->status === ListingStatus::Reserved)
            ->map(fn (Listing $listing) => $listing->checkout)
            ->first(fn (?Checkout $checkout) => $checkout?->isPending() && $checkout->buyer_id === $buyer->id);
    }
}
