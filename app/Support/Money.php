<?php

namespace App\Support;

/**
 * Affichage des montants. Tous les montants sont stockés en centimes, en nombres entiers (RG-09) :
 * la conversion en euros n'a lieu qu'ici, au moment d'afficher.
 */
final class Money
{
    /**
     * 1999 → « 19,99 € », 1000000 → « 10 000,00 € ».
     */
    public static function format(int $cents): string
    {
        return number_format($cents / 100, 2, ',', ' ').' €';
    }
}
