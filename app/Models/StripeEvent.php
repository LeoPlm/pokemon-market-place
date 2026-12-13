<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Événement de webhook Stripe déjà reçu (table stripe_events) : garantit qu'un événement n'est traité qu'une fois.
 *
 * Utilisation dans le contrôleur du webhook :
 *     if (! StripeEvent::record($event->id, $event->type)) { return response()->noContent(); } // déjà reçu
 */
class StripeEvent extends Model
{
    /** La clé primaire est l'id de Stripe (evt_…), une chaîne, pas un entier auto-incrémenté. */
    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'processed_at' => 'datetime',
        ];
    }

    /**
     * Enregistre l'événement s'il n'a encore jamais été reçu.
     * insertOrIgnore s'appuie sur la clé primaire : même deux requêtes simultanées ne passent pas toutes les deux.
     *
     * @return bool true si c'est la première réception (à traiter), false si c'est un doublon (à ignorer)
     */
    public static function record(string $id, string $type): bool
    {
        return static::query()->insertOrIgnore([
            'id' => $id,
            'type' => $type,
            'created_at' => now(),
            'updated_at' => now(),
        ]) === 1;
    }

    /**
     * À appeler par le job une fois l'événement traité sans erreur.
     */
    public static function markProcessed(string $id): void
    {
        static::query()->whereKey($id)->update(['processed_at' => now()]);
    }
}
