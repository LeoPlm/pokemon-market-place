<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Photo jointe à un litige, sur le disque privé « local » : servie par DisputePhotoController, après contrôle.
 */
class DisputePhoto extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<Dispute, $this>
     */
    public function dispute(): BelongsTo
    {
        return $this->belongsTo(Dispute::class);
    }
}
