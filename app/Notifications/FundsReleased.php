<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Concerns\SentByMailAndSite;
use App\Support\Money;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email au vendeur : la commande est terminée et son argent lui est versé (RG-24).
 */
class FundsReleased extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Order $order) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Commande n° '.$this->order->id.' terminée',
            'body' => Money::format($this->order->sellerPayout()).' versés sur votre compte Stripe.',
            'url' => route('orders.show', $this->order),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Commande n° '.$this->order->id.' terminée : paiement envoyé')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('La commande n° '.$this->order->id.' est terminée. Nous avons versé '
                .Money::format($this->order->sellerPayout()).' (prix des cartes + port) sur votre compte Stripe.')
            ->line('Stripe le vire ensuite sur votre compte bancaire, selon le calendrier de votre tableau de bord Stripe.')
            ->action('Voir la commande', route('orders.show', $this->order));
    }
}
