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
 * Email de confirmation de commande à l'acheteur (paiement validé). Envoyé par la queue.
 */
class OrderConfirmed extends Notification implements ShouldQueue
{
    use Queueable, SentByMailAndSite;

    public function __construct(public Order $order) {}

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function siteMessage(object $notifiable): array
    {
        return [
            'title' => 'Commande n° '.$this->order->id.' confirmée',
            'body' => 'Votre argent reste bloqué jusqu\'à ce que vous confirmiez la réception.',
            'url' => route('orders.show', $this->order),
        ];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $mail = (new MailMessage)
            ->subject('Commande n° '.$this->order->id.' confirmée')
            ->greeting('Bonjour '.$notifiable->username.',')
            ->line('Votre paiement est validé. Voici votre commande :');

        foreach ($this->order->listings as $listing) {
            $mail->line('• '.$listing->card->title().' ('.$listing->conditionLabel().') : '.$listing->formattedPrice());
        }

        return $mail
            ->line('Frais de port : '.Money::format($this->order->shipping_fee))
            ->line('Protection acheteur : '.Money::format($this->order->protection_fee))
            ->line('**Total payé : '.Money::format($this->order->total).'**')
            ->line('Le vendeur a '.config('marketplace.orders.shipping_deadline_days').' jours pour expédier votre commande. Votre argent reste bloqué par la plateforme jusqu\'à ce que vous confirmiez la réception.')
            ->action('Suivre ma commande', route('orders.show', $this->order));
    }
}
