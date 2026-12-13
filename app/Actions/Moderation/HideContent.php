<?php

namespace App\Actions\Moderation;

use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\User;
use App\Notifications\ContentHidden;
use Illuminate\Support\Facades\DB;

/**
 * Masquer une annonce ou un commentaire (RG-12, US-21) : le contenu disparaît du site, les signalements en attente
 * sur ce contenu passent « sanctionnés » (US-20), l'action est journalisée et l'auteur reçoit le motif.
 * Le droit (policy hide) est contrôlé avant l'appel. Une annonce passe par la machine à états (disponible → masquée).
 */
class HideContent
{
    public function handle(User $moderator, Listing|Comment $content, string $reason): void
    {
        DB::transaction(function () use ($moderator, $content, $reason) {
            if ($content instanceof Listing) {
                $content->transitionTo(ListingStatus::Hidden);
            } else {
                $content->forceFill(['is_hidden' => true, 'hidden_reason' => $reason])->save();
            }

            $content->reports()->where('status', ReportStatus::Pending)->update(['status' => ReportStatus::ActionTaken]);

            ModerationLog::record(
                $moderator,
                $content instanceof Listing ? ModerationAction::ListingHidden : ModerationAction::CommentHidden,
                $content,
                $reason,
            );
        });

        $author = $content instanceof Listing ? $content->seller : $content->user;
        $author->notify(new ContentHidden($content, $reason));
    }
}
