<?php

namespace App\Models;

use App\Enums\CheckoutStatus;
use App\Enums\ShippingMethod;
use Database\Factories\CheckoutFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entité Paiement du MCD (table checkouts) : une tentative de paiement d'une commande, pour un seul vendeur.
 * Pas de $fillable : rempli uniquement par App\Actions\Checkout\StartCheckout, jamais depuis un formulaire.
 */
class Checkout extends Model
{
    /** @use HasFactory<CheckoutFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => CheckoutStatus::class,
            'subtotal' => 'integer',
            'shipping_method' => ShippingMethod::class,
            'shipping_fee' => 'integer',
            'protection_fee' => 'integer',
            'total' => 'integer',
            'expires_at' => 'datetime',
        ];
    }

    /**
     * Acheteur (« Régler »).
     *
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * Annonces réservées par ce paiement (« Réserver »), toutes du même vendeur (RG-18).
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Commande créée quand le paiement est validé (« Aboutir », tâche n° 22).
     *
     * @return BelongsTo<Order, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function isPending(): bool
    {
        return $this->status === CheckoutStatus::Pending;
    }
}
