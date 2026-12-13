<?php

namespace App\Console\Commands;

use App\Actions\Orders\ConfirmReception;
use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Console\Command;
use Throwable;

/**
 * RG-23 : sans action de l'acheteur 7 jours (paramétrable) après l'expédition, la réception est confirmée
 * automatiquement et le vendeur payé (RG-24). Une commande en litige n'est plus « expédiée » : elle n'est pas
 * concernée (RG-25). Lancée toutes les heures par le scheduler (routes/console.php).
 */
class AutoConfirmOrders extends Command
{
    protected $signature = 'orders:auto-confirm';

    protected $description = 'Confirme la réception des commandes expédiées depuis le délai (RG-23)';

    public function handle(ConfirmReception $confirm): int
    {
        $limit = now()->subDays((int) config('marketplace.orders.auto_confirm_days'));
        $confirmed = 0;

        Order::query()
            ->where('status', OrderStatus::Shipped)
            ->where('shipped_at', '<=', $limit)
            ->each(function (Order $order) use ($confirm, &$confirmed) {
                try {
                    $confirmed += (int) $confirm->handle($order);
                } catch (Throwable $e) {
                    report($e);
                }
            });

        $this->info("{$confirmed} commande(s) confirmée(s).");

        return self::SUCCESS;
    }
}
