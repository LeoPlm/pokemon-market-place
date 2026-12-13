<?php

namespace App\Notifications;

use App\Models\Order;
use App\Notifications\Concerns\SentByMailAndSite;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Email à l'acheteur : sa commande est expédiée, avec le numéro de suivi (RG-21, RG-23).
 */
class OrderShipped extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Order $order) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Commande n° '.$this->order->id.' expédiée',
            'body' => 'Numéro de suivi : '.$this->order->tracking_number,
            'url' => route('orders.show', $this->order),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;

        return (new MailMessage)
            ->subject('Commande n° '.$order->id.' expédiée')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('Le vendeur a expédié votre commande. Numéro de suivi : **'.$order->tracking_number.'**.')
            ->line('À réception, vérifiez vos cartes puis confirmez la réception : le vendeur sera alors payé. '
                .'Un problème ? Ouvrez un litige depuis la commande : les fonds restent bloqués.')
            ->line('Sans action de votre part, la réception sera confirmée automatiquement le '
                .$order->autoConfirmDate()?->timezone('Europe/Paris')->format('d/m/Y').'.')
            ->action('Suivre ma commande', route('orders.show', $order));
    }
}
