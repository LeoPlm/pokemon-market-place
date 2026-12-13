<?php

namespace App\Console\Commands;

use App\Actions\Checkout\ReleaseCheckout;
use App\Enums\CheckoutStatus;
use App\Models\Checkout;
use Illuminate\Console\Command;

/**
 * RG-19 : sans paiement réussi au bout de 30 minutes, les annonces réservées redeviennent disponibles.
 * Lancée chaque minute par le scheduler (routes/console.php). Stripe ferme lui-même sa page de paiement à
 * l'heure d'expiration : aucun paiement ne peut plus aboutir ensuite. La marge laisse au webhook d'un paiement
 * validé à la toute dernière seconde le temps d'arriver.
 */
class ReleaseExpiredCheckouts extends Command
{
    protected $signature = 'checkouts:release-expired';

    protected $description = 'Libère les annonces des paiements non aboutis après le délai de réservation (RG-19)';

    public function handle(ReleaseCheckout $release): int
    {
        $limit = now()->subMinutes((int) config('marketplace.checkout.release_grace_minutes'));
        $released = 0;

        Checkout::query()
            ->where('status', CheckoutStatus::Pending)
            ->where('expires_at', '<=', $limit)
            ->each(function (Checkout $checkout) use ($release, &$released) {
                $released += (int) $release->handle($checkout);
            });

        $this->info("{$released} réservation(s) libérée(s).");

        return self::SUCCESS;
    }
}
