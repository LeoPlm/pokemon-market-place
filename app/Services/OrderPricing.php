<?php

namespace App\Services;

use App\Enums\ShippingMethod;
use App\Models\Listing;
use InvalidArgumentException;

/**
 * Le seul endroit qui calcule de l'argent (RG-14 à RG-17) : fiche annonce, panier et paiement l'utilisent tous.
 * Les tarifs viennent de config/marketplace.php (paramétrables par le .env), jamais d'un formulaire :
 * le prix d'une carte est relu en base, le navigateur n'envoie que des identifiants d'annonces.
 * Calculs en centimes, en nombres entiers : pas d'erreur d'arrondi des float (0,1 + 0,2 ≠ 0,3).
 */
class OrderPricing
{
    /**
     * Prix d'une commande : des annonces d'un même vendeur, expédiées ensemble (RG-18).
     *
     * @param  iterable<Listing>  $listings
     */
    public function quote(iterable $listings): PriceQuote
    {
        $subtotal = 0;
        $methods = [];

        foreach ($listings as $listing) {
            $subtotal += $listing->price;
            $methods[] = $listing->shipping_method;
        }

        if ($methods === []) {
            throw new InvalidArgumentException('Une commande contient au moins une annonce.');
        }

        $shippingMethod = $this->shippingMethod($methods, $subtotal);

        return new PriceQuote(
            subtotal: $subtotal,
            shippingMethod: $shippingMethod,
            shippingFee: $this->shippingFee($shippingMethod),
            protectionFee: $this->protectionFee($subtotal),
        );
    }

    /**
     * RG-15 : pour un lot, le mode le plus protecteur des annonces s'applique,
     * et le colis assuré est obligatoire quand les cartes dépassent 100 €.
     *
     * @param  list<ShippingMethod>  $methods
     */
    public function shippingMethod(array $methods, int $subtotal): ShippingMethod
    {
        if ($subtotal > (int) config('marketplace.shipping.insured_threshold')
            || in_array(ShippingMethod::InsuredParcel, $methods, true)) {
            return ShippingMethod::InsuredParcel;
        }

        return ShippingMethod::TrackedLetter;
    }

    public function shippingFee(ShippingMethod $method): int
    {
        return (int) config("marketplace.shipping.rates.{$method->value}");
    }

    /**
     * RG-14 : 0,70 € + 5 % du prix des cartes, arrondi au centime le plus proche.
     * Le pourcentage est en points de base (500 = 5 %) : 31 000 c × 500 / 10 000 = 1 550 c.
     * L'arrondi se fait en entiers : on ajoute la moitié du diviseur avant la division entière.
     */
    public function protectionFee(int $subtotal): int
    {
        $fixed = (int) config('marketplace.fees.protection_fixed');
        $rate = (int) config('marketplace.fees.protection_rate');

        return $fixed + intdiv($subtotal * $rate + 5_000, 10_000);
    }
}
