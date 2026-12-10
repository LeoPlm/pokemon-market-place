<?php

namespace App\Enums;

/**
 * Statut d'une commande. La commande naît au statut « payée » (webhook Stripe, RG-20).
 * Les fonds ne sortent de la plateforme que vers le vendeur (Completed) ou vers l'acheteur (Refunded).
 */
enum OrderStatus: string
{
    case Paid = 'paid';
    case Shipped = 'shipped';
    case Disputed = 'disputed';
    case Completed = 'completed';
    case Refunded = 'refunded';

    public function label(): string
    {
        return match ($this) {
            self::Paid => 'Payée',
            self::Shipped => 'Expédiée',
            self::Disputed => 'En litige',
            self::Completed => 'Terminée',
            self::Refunded => 'Remboursée',
        };
    }

    /**
     * Couleur du badge de statut (composant flux:badge).
     */
    public function color(): string
    {
        return match ($this) {
            self::Paid => 'amber',
            self::Shipped => 'sky',
            self::Disputed => 'red',
            self::Completed => 'green',
            self::Refunded => 'zinc',
        };
    }

    /**
     * Machine à états (cycle de vie, AGENT.md §5) : tout ce qui n'est pas listé est interdit.
     * - payée → expédiée (le vendeur saisit le suivi, RG-21) ou remboursée (annulation, RG-21 et RG-22) ;
     * - expédiée → terminée (réception confirmée, RG-23 et RG-24) ou en litige (RG-25) ;
     * - en litige → remboursée ou terminée (décision du modérateur, RG-26).
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Paid => [self::Shipped, self::Refunded],
            self::Shipped => [self::Completed, self::Disputed],
            self::Disputed => [self::Completed, self::Refunded],
            self::Completed, self::Refunded => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }

    /**
     * Commande en cours : les fonds sont encore conservés par la plateforme (séquestre).
     */
    public function isOpen(): bool
    {
        return in_array($this, [self::Paid, self::Shipped, self::Disputed], true);
    }

    /**
     * @return list<self>
     */
    public static function open(): array
    {
        return [self::Paid, self::Shipped, self::Disputed];
    }
}
