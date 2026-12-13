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
 * Email au vendeur : ses cartes sont vendues, il doit expédier (RG-21). Envoyé par la queue.
 */
class CardsSold extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Order $order) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Vous avez vendu ! Commande n° '.$this->order->id,
            'body' => 'Expédiez avant le '.$this->order->shippingDeadline()->timezone('Europe/Paris')->format('d/m/Y').' et saisissez le numéro de suivi.',
            'url' => route('orders.show', $this->order),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $order = $this->order;

        $mail = (new MailMessage)
            ->subject('Vente confirmée : commande n° '.$order->id)
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('Bonne nouvelle, vous avez vendu :');

        foreach ($order->listings as $listing) {
            $mail->line('• '.$listing->card->title().' : '.$listing->formattedPrice());
        }

        return $mail
            ->line('À expédier à : '.$order->shipping_first_name.' '.$order->shipping_last_name.', '
                .$order->shipping_address.', '.$order->shipping_postal_code.' '.$order->shipping_city.' ('.$order->shipping_country.')')
            ->line('Vous avez **'.config('marketplace.orders.shipping_deadline_days').' jours** pour expédier la commande et saisir le numéro de suivi, sinon elle sera annulée et l\'acheteur remboursé.')
            // RG-17 : le vendeur touche le prix des cartes + le port, relus dans la commande (montants figés)
            ->line('Vous recevrez '.Money::format($order->subtotal + $order->shipping_fee).' (prix des cartes + port) dès que l\'acheteur aura confirmé la réception.')
            ->action('Expédier la commande', route('orders.show', $order));
    }
}
