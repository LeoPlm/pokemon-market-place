<?php

namespace App\Exceptions;

use App\Enums\OrderStatus;
use DomainException;

/**
 * Levée quand on tente une transition de statut absente du cycle de vie d'une commande.
 */
class InvalidOrderTransition extends DomainException
{
    public static function between(OrderStatus $from, OrderStatus $to): self
    {
        return new self("Transition interdite : {$from->label()} → {$to->label()}.");
    }
}
