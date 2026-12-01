<?php

namespace App\Models;

use App\Services\ListingPhotoStorage;
use Database\Factories\ListingPhotoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entité Photo du MCD (table listing_photos).
 */
class ListingPhoto extends Model
{
    /** @use HasFactory<ListingPhotoFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'path',
        'position',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
        ];
    }

    /**
     * Annonce illustrée (« Illustrer »).
     *
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /**
     * Adresse publique de la photo, quel que soit le disque (local ou S3).
     */
    public function url(): string
    {
        return ListingPhotoStorage::disk()->url($this->path);
    }

    public function thumbnailUrl(): string
    {
        return ListingPhotoStorage::disk()->url(ListingPhotoStorage::thumbnailPath($this->path));
    }
}
