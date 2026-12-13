<?php

namespace App\Models;

use Database\Factories\ReviewFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Entité Avis du MCD (table reviews).
 */
class Review extends Model
{
    /** @use HasFactory<ReviewFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'rating',
        'comment',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'seller_replied_at' => 'datetime',
        ];
    }

    /**
     * Avis reçus par un vendeur : le vendeur noté se retrouve par les annonces de la commande (RG-18).
     *
     * @param  Builder<Review>  $query
     */
    public function scopeReceivedBy(Builder $query, User $seller): void
    {
        $query->whereIn('order_id', Listing::query()->select('order_id')->where('seller_id', $seller->id)->whereNotNull('order_id'));
    }

    /**
     * Même chose dans une sous-requête : $column est la colonne qui porte l'id du vendeur (jamais une saisie).
     *
     * @param  Builder<Review>  $query
     */
    public function scopeReceivedByColumn(Builder $query, string $column): void
    {
        $query->whereIn('order_id', Listing::query()->select('order_id')->whereColumn('seller_id', $column)->whereNotNull('order_id'));
    }

    /**
     * Commande notée (« NOTER »).
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }
}
