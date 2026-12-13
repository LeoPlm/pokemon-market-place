<?php

namespace App\Actions\Comments;

use App\Models\Comment;
use App\Models\Listing;
use App\Models\User;
use App\Notifications\CommentPosted;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Publie un commentaire public sous une annonce, ou une réponse (RG-30, US-11).
 * Le droit (CommentPolicy::create) et la validation du contenu sont faits avant l'appel.
 * - anti-spam : nombre de commentaires par minute limité (paramétrable) ;
 * - un seul niveau de réponse : répondre à une réponse la rattache à la question d'origine ;
 * - la personne concernée est prévenue : le vendeur pour une question, l'auteur de la question pour une réponse.
 */
class PostComment
{
    /**
     * @throws ValidationException si l'utilisateur publie trop de commentaires
     */
    public function handle(User $author, Listing $listing, string $content, ?Comment $parent = null): Comment
    {
        $key = 'comment:'.$author->id;

        if (RateLimiter::tooManyAttempts($key, (int) config('marketplace.comments.per_minute'))) {
            throw ValidationException::withMessages([
                'content' => 'Vous publiez trop de commentaires. Réessayez dans '.RateLimiter::availableIn($key).' secondes.',
            ]);
        }

        RateLimiter::hit($key, 60);

        $root = $parent->parent ?? $parent;

        $comment = new Comment(['content' => $content]);
        $comment->forceFill([
            'listing_id' => $listing->id,
            'user_id' => $author->id,
            'parent_id' => $root?->id,
        ])->save();

        $recipient = $root === null || $root->user_id === $author->id ? $listing->seller : $root->user;

        if (! $recipient->is($author)) {
            $recipient->notify(new CommentPosted($comment));
        }

        return $comment;
    }
}
