<?php

namespace App\Notifications\Concerns;

/**
 * Notification envoyée par email ET affichée sur le site (page « Notifications », tâche n° 34).
 * La classe décrit sa version courte avec siteMessage() ; elle est stockée dans la table notifications.
 */
trait SentByMailAndSite
{
    /**
     * @return array{title: string, body: string, url: string}
     */
    abstract public function siteMessage(object $notifiable): array;

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    /**
     * @return array{title: string, body: string, url: string}
     */
    public function toArray(object $notifiable): array
    {
        return $this->siteMessage($notifiable);
    }
}
