<?php

namespace App\Enums;

/**
 * Type d'une action de modération, enregistrée dans le journal (moderation_logs).
 */
enum ModerationAction: string
{
    case ListingHidden = 'listing_hidden';
    case ListingUnhidden = 'listing_unhidden';
    case CommentHidden = 'comment_hidden';
    case CommentUnhidden = 'comment_unhidden';
    case ReportDismissed = 'report_dismissed';
    case UserSuspended = 'user_suspended';
    case UserUnsuspended = 'user_unsuspended';
    case RoleChanged = 'role_changed';
    case DisputeResolved = 'dispute_resolved';

    public function label(): string
    {
        return match ($this) {
            self::ListingHidden => 'Annonce masquée',
            self::ListingUnhidden => 'Annonce réaffichée',
            self::CommentHidden => 'Commentaire masqué',
            self::CommentUnhidden => 'Commentaire réaffiché',
            self::ReportDismissed => 'Signalement classé',
            self::UserSuspended => 'Compte suspendu',
            self::UserUnsuspended => 'Suspension levée',
            self::RoleChanged => 'Rôle modifié',
            self::DisputeResolved => 'Litige tranché',
        };
    }
}
