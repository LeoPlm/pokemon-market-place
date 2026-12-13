<?php

namespace App\Policies;

use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;

/**
 * Droits sur les signalements (RG-13).
 */
class ReportPolicy
{
    /**
     * Signaler une annonce ou un commentaire : compte actif hors équipe (l'équipe masque directement),
     * jamais son propre contenu. Le « une seule fois par contenu » est garanti par la base (unique).
     * Appel : $user->can('create', [Report::class, $listingOuCommentaire]).
     */
    public function create(User $user, Listing|Comment $target): bool
    {
        $author = $target instanceof Listing ? $target->seller() : $target->user();

        return $user->canTrade() && ! $author->is($user);
    }

    /**
     * Traiter un signalement (classer ou sanctionner) : l'équipe, tant qu'il est en attente.
     */
    public function handle(User $user, Report $report): bool
    {
        return $user->canModerate() && $report->status === ReportStatus::Pending;
    }
}
