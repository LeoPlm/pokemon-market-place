<?php

namespace App\Actions\Reviews;

use App\Models\Review;

/**
 * Réponse publique du vendeur à un avis (RG-29, US-19) : une seule fois, sans modification ensuite.
 * Le droit (ReviewPolicy::reply) est contrôlé avant l'appel ; la mise à jour conditionnelle évite qu'un double
 * envoi écrase la première réponse.
 */
class ReplyToReview
{
    public function handle(Review $review, string $reply): bool
    {
        $updated = Review::query()
            ->whereKey($review->id)
            ->whereNull('seller_reply')
            ->update(['seller_reply' => $reply, 'seller_replied_at' => now()]);

        $review->refresh();

        return $updated === 1;
    }
}
