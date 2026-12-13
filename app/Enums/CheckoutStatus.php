<?php

namespace App\Enums;

/**
 * Statut d'une tentative de paiement (table checkouts).
 * Pending : l'acheteur est sur la page Stripe, ses annonces sont réservées (RG-19).
 * Paid : le webhook Stripe a validé le paiement, la commande est créée (RG-20, tâche n° 22).
 * Expired : abandonné, annulé ou délai dépassé ; les annonces sont redevenues disponibles.
 */
enum CheckoutStatus: string
{
    case Pending = 'pending';
    case Paid = 'paid';
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'En attente de paiement',
            self::Paid => 'Payé',
            self::Expired => 'Expiré',
        };
    }
}
