<?php

namespace App\Console\Commands;

use App\Actions\Orders\RefundOrder;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;
use Throwable;

/**
 * RG-21 : une commande payée et non expédiée au bout de 5 jours (paramétrable) est annulée et l'acheteur
 * intégralement remboursé. Lancée toutes les heures par le scheduler (routes/console.php).
 * Une erreur Stripe sur une commande n'empêche pas de traiter les suivantes : elle sera retentée au passage suivant.
 */
class CancelUnshippedOrders extends Command
{
    protected $signature = 'orders:cancel-unshipped';

    protected $description = 'Annule et rembourse les commandes non expédiées dans le délai (RG-21)';

    public function handle(RefundOrder $refund): int
    {
        $limit = now()->subDays((int) config('marketplace.orders.shipping_deadline_days'));
        $cancelled = 0;

        Order::query()
            ->where('status', OrderStatus::Paid)
            ->where('paid_at', '<=', $limit)
            ->each(function (Order $order) use ($refund, &$cancelled) {
                try {
                    $cancelled += (int) $refund->handle($order, null, 'délai d\'expédition dépassé');
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $this->info("{$cancelled} commande(s) annulée(s) et remboursée(s).");

        return self::SUCCESS;
    }
}
