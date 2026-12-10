<?php

namespace App\Actions\Moderation;

use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Réafficher un contenu masqué (masquée → disponible pour une annonce). Journalisé.
 * Le droit (policy unhide) est contrôlé avant l'appel.
 */
class RestoreContent
{
    public function handle(User $moderator, Listing|Comment $content): void
    {
        DB::transaction(function () use ($moderator, $content) {
            if ($content instanceof Listing) {
                $content->transitionTo(ListingStatus::Available);
            } else {
                $content->forceFill(['is_hidden' => false, 'hidden_reason' => null])->save();
            }

            ModerationLog::record(
                $moderator,
                $content instanceof Listing ? ModerationAction::ListingUnhidden : ModerationAction::CommentUnhidden,
                $content,
            );
        });
    }
}
