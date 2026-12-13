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
 * Email à l'acheteur et au vendeur : la commande est annulée et l'acheteur intégralement remboursé
 * (RG-21, RG-22, RG-26), avec le motif.
 */
class OrderRefunded extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Order $order, public string $reason) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Commande n° '.$this->order->id.' remboursée',
            'body' => 'Motif : '.$this->reason,
            'url' => route('orders.show', $this->order),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $isBuyer = $notifiable->id === $this->order->buyer_id;

        return (new MailMessage)
            ->subject('Commande n° '.$this->order->id.' remboursée')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('La commande n° '.$this->order->id.' est annulée. Motif : '.$this->reason.'.')
            ->line($isBuyer
                ? 'Vous êtes remboursé de '.Money::format($this->order->total).', frais de protection compris. '
                    .'Le remboursement apparaît sur votre compte sous 5 à 10 jours.'
                : 'L\'acheteur est intégralement remboursé : aucun versement ne sera fait pour cette commande.')
            ->action('Voir la commande', route('orders.show', $this->order));
    }
}
