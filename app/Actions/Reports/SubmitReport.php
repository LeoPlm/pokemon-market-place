<?php

namespace App\Actions\Reports;

use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ContentHidden;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

/**
 * Signale une annonce ou un commentaire (RG-13, US-12). Le droit (ReportPolicy::create) et la validation sont
 * faits avant l'appel.
 * - une seule fois par utilisateur et par élément : garanti par la base (index unique), même en cas de double clic ;
 * - au-delà de 3 signalements distincts en attente (paramétrable), l'annonce est masquée automatiquement.
 *   Les signalements restent « en attente » : c'est un modérateur qui confirme ou qui réaffiche.
 */
class SubmitReport
{
    /**
     * @return bool false si l'utilisateur avait déjà signalé cet élément
     */
    public function handle(User $reporter, Listing|Comment $target, string $reason, ?string $description = null): bool
    {
        $report = new Report(['reason' => $reason, 'description' => $description]);
        $report->forceFill([
            'reporter_id' => $reporter->id,
            'listing_id' => $target instanceof Listing ? $target->id : null,
            'comment_id' => $target instanceof Comment ? $target->id : null,
            'status' => ReportStatus::Pending,
        ]);

        try {
            $report->save();
        } catch (UniqueConstraintViolationException) {
            return false;
        }

        if ($target instanceof Listing) {
            $this->hideIfTooManyReports($target);
        }

        return true;
    }

    private function hideIfTooManyReports(Listing $listing): void
    {
        $reason = 'Annonce signalée par plusieurs membres : masquée en attendant la vérification d\'un modérateur';

        $hidden = DB::transaction(function () use ($listing, $reason) {
            // Verrou : deux signalements simultanés ne masquent (et ne préviennent) qu'une fois
            $locked = Listing::query()->lockForUpdate()->find($listing->id);
            $pending = Report::query()->where('listing_id', $listing->id)->where('status', ReportStatus::Pending)->count();

            // Une annonce réservée (paiement en cours) n'est pas masquée : même règle que ListingPolicy::hide
            if ($locked?->status !== ListingStatus::Available || $pending <= (int) config('marketplace.reports.auto_hide_above')) {
                return false;
            }

            $locked->transitionTo(ListingStatus::Hidden);
            ModerationLog::record(null, ModerationAction::ListingHidden, $locked, $reason);

            return true;
        });

        if ($hidden) {
            $listing->refresh()->seller->notify(new ContentHidden($listing, $reason));
        }
    }
}
