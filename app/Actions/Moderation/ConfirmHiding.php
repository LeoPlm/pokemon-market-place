<?php

namespace App\Actions\Moderation;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Un modérateur confirme le masquage automatique d'une annonce (RG-13) : elle reste masquée et ses signalements
 * en attente passent « sanctionnés ». Pour l'annuler, c'est RestoreContent (« Réafficher »).
 */
class ConfirmHiding
{
    public function handle(User $moderator, Listing $listing): void
    {
        DB::transaction(function () use ($moderator, $listing) {
            $listing->reports()->where('status', ReportStatus::Pending)->update(['status' => ReportStatus::ActionTaken]);
            ModerationLog::record($moderator, ModerationAction::ListingHidden, $listing, 'Masquage automatique confirmé');
        });
    }
}
