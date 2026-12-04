<?php

namespace App\Services;

use App\Enums\ShippingMethod;

/**
 * Détail du prix d'une commande (un seul vendeur), en centimes. Produit par OrderPricing uniquement.
 * Ces montants sont recopiés tels quels dans la commande au moment de l'achat (RG-16) : jamais recalculés ensuite.
 */
final readonly class PriceQuote
{
    public function __construct(
        public int $subtotal,               // somme des prix des cartes
        public ShippingMethod $shippingMethod,
        public int $shippingFee,            // RG-15 : une fois par commande
        public int $protectionFee,          // RG-14 : rémunération de la plateforme
    ) {}

    /**
     * RG-16 : total payé par l'acheteur.
     */
    public function total(): int
    {
        return $this->subtotal + $this->shippingFee + $this->protectionFee;
    }

    /**
     * RG-17 : montant versé au vendeur à la confirmation de réception (prix des cartes + port).
     * La plateforme garde les frais de protection.
     */
    public function sellerPayout(): int
    {
        return $this->subtotal + $this->shippingFee;
    }
}
