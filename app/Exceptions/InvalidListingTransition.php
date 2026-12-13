<?php

namespace App\Exceptions;

use App\Enums\ListingStatus;
use DomainException;

/**
 * Levée quand on tente une transition de statut absente du cycle de vie d'une annonce.
 */
class InvalidListingTransition extends DomainException
{
    public static function between(ListingStatus $from, ListingStatus $to): self
    {
        return new self("Transition interdite : {$from->label()} → {$to->label()}.");
    }
}
