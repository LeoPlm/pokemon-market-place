<?php

namespace App\Actions\Reviews;

use App\Models\Order;
use App\Models\Review;
use App\Notifications\ReviewReceived;

/**
 * L'acheteur note le vendeur (RG-28, US-09) : note entière de 1 à 5, avis facultatif de 500 caractères au plus.
 * Le droit (ReviewPolicy::create : acheteur, commande terminée depuis 14 jours au plus, pas encore notée) et la
 * validation sont faits avant l'appel. L'unicité est aussi garantie par la base (reviews.order_id unique).
 */
class SubmitReview
{
    public function handle(Order $order, int $rating, ?string $comment = null): Review
    {
        $review = new Review(['rating' => $rating, 'comment' => $comment]);
        $review->forceFill(['order_id' => $order->id])->save();

        $order->loadMissing('listings.seller');
        $order->seller()?->notify(new ReviewReceived($review));

        return $review;
    }
}
