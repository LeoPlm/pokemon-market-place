<?php

namespace App\Enums;

/**
 * Statut d'une annonce (cycle de vie du cahier des charges fonctionnel).
 * Les transitions autorisées sont contrôlées par une machine à états (tâche « Gérer mes annonces »).
 */
enum ListingStatus: string
{
    case Available = 'available';
    case Reserved = 'reserved';
    case Sold = 'sold';
    case Withdrawn = 'withdrawn';
    case Hidden = 'hidden';

    public function label(): string
    {
        return match ($this) {
            self::Available => 'Disponible',
            self::Reserved => 'Réservée',
            self::Sold => 'Vendue',
            self::Withdrawn => 'Retirée',
            self::Hidden => 'Masquée',
        };
    }

    /**
     * Couleur du badge de statut (composant flux:badge).
     */
    public function color(): string
    {
        return match ($this) {
            self::Available => 'green',
            self::Reserved => 'amber',
            self::Sold => 'sky',
            self::Withdrawn => 'zinc',
            self::Hidden => 'red',
        };
    }

    /**
     * Machine à états : les statuts atteignables depuis celui-ci (cycle de vie, AGENT.md §5).
     * Tout ce qui n'est pas listé ici est interdit.
     *
     * @return list<self>
     */
    public function allowedTransitions(): array
    {
        return match ($this) {
            self::Available => [self::Reserved, self::Withdrawn, self::Hidden],
            self::Reserved => [self::Sold, self::Available, self::Hidden],
            self::Withdrawn => [self::Available],
            self::Hidden => [self::Available],
            self::Sold => [],
        };
    }

    public function canTransitionTo(self $status): bool
    {
        return in_array($status, $this->allowedTransitions(), true);
    }
}
