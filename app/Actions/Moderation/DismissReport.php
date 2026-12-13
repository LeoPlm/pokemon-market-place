<?php

namespace App\Actions\Moderation;

use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Classer un signalement sans suite (US-20). Journalisé. Le droit (ReportPolicy::handle) est contrôlé avant l'appel.
 */
class DismissReport
{
    public function handle(User $moderator, Report $report): void
    {
        DB::transaction(function () use ($moderator, $report) {
            $report->forceFill(['status' => ReportStatus::Dismissed])->save();
            ModerationLog::record($moderator, ModerationAction::ReportDismissed, $report);
        });
    }
}
