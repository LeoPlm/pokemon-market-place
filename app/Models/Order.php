<?php

namespace App\Models;

use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use Carbon\CarbonInterface;
use Database\Factories\OrderFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Entité Commande du MCD (table orders).
 * Pas de $fillable : une commande n'est jamais remplie depuis un formulaire,
 * uniquement par le code métier (webhook Stripe, RG-20), attribut par attribut.
 */
class Order extends Model
{
    /** @use HasFactory<OrderFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'subtotal' => 'integer',
            'shipping_fee' => 'integer',
            'protection_fee' => 'integer',
            'total' => 'integer',
            'status' => OrderStatus::class,
            'paid_at' => 'datetime',
            'shipped_at' => 'datetime',
            'received_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * Machine à états de la commande (OrderStatus::canTransitionTo), sur le modèle de Listing::transitionTo().
     * La mise à jour est conditionnelle (« seulement si le statut en base est encore $from ») : deux actions
     * simultanées (l'acheteur confirme pendant que la tâche planifiée confirme) ne peuvent pas réussir toutes
     * les deux. Les autres attributs ($extra : numéro de suivi, dates, ids Stripe) sont écrits dans la même requête.
     * Chaque transition est tracée dans order_status_history, avec sa date et son auteur (nul = automatique).
     *
     * @param  array<string, mixed>  $extra
     *
     * @throws InvalidOrderTransition
     */
    public function transitionTo(OrderStatus $status, ?User $by = null, ?string $note = null, array $extra = []): void
    {
        $from = $this->status;

        if (! $from->canTransitionTo($status)) {
            throw InvalidOrderTransition::between($from, $status);
        }

        $this->forceFill([...$extra, 'status' => $status]);
        $this->updateTimestamps();

        $updated = static::query()
            ->whereKey($this->id)
            ->where('status', $from->value)
            ->update($this->getDirty());

        if ($updated === 0) {
            $this->refresh();

            throw InvalidOrderTransition::between($from, $status);
        }

        $this->syncOriginal();
        $this->recordStatus($from, $status, $by, $note);
    }

    /**
     * Ajoute une ligne à l'historique. Appelée par transitionTo(), et une fois à la naissance de la commande.
     */
    public function recordStatus(?OrderStatus $from, OrderStatus $to, ?User $by = null, ?string $note = null): void
    {
        $this->history()->create([
            'from_status' => $from,
            'to_status' => $to,
            'user_id' => $by?->id,
            'note' => $note,
        ]);
    }

    /**
     * RG-17 : montant versé au vendeur = prix des cartes + frais de port. Lu dans les montants figés à l'achat
     * (RG-16) : la plateforme garde les frais de protection.
     */
    public function sellerPayout(): int
    {
        return $this->subtotal + $this->shipping_fee;
    }

    /**
     * RG-21 : date limite d'expédition (paiement + 5 jours, paramétrable).
     */
    public function shippingDeadline(): CarbonInterface
    {
        return $this->paid_at->copy()->addDays((int) config('marketplace.orders.shipping_deadline_days'));
    }

    /**
     * RG-23 : date de confirmation automatique (expédition + 7 jours, paramétrable), nulle avant l'expédition.
     */
    public function autoConfirmDate(): ?CarbonInterface
    {
        return $this->shipped_at?->copy()->addDays((int) config('marketplace.orders.auto_confirm_days'));
    }

    /**
     * RG-28 : date limite pour noter le vendeur (fin de la commande + 14 jours, paramétrable), nulle avant la fin.
     */
    public function reviewDeadline(): ?CarbonInterface
    {
        return $this->closed_at?->copy()->addDays((int) config('marketplace.reviews.window_days'));
    }

    /**
     * Vendeur de la commande : toutes ses annonces sont du même vendeur (RG-18).
     */
    public function seller(): ?User
    {
        return $this->listings->first()?->seller;
    }

    /**
     * Cet utilisateur est-il le vendeur de la commande ?
     * Une commande ne regroupe que des annonces d'un même vendeur (RG-18).
     */
    public function isSoldBy(User $user): bool
    {
        return $this->listings()->where('seller_id', $user->id)->exists();
    }

    /**
     * Les commandes vendues par cet utilisateur (« Mes ventes »).
     *
     * @param  Builder<Order>  $query
     */
    public function scopeSoldBy(Builder $query, User $seller): void
    {
        $query->whereHas('listings', fn (Builder $listings) => $listings->where('seller_id', $seller->id));
    }

    /**
     * Acheteur (« PASSER »).
     *
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * Annonces achetées, toutes du même vendeur (« DONNER LIEU », RG-18).
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }

    /**
     * Paiement Stripe dont la commande est issue (« Aboutir »).
     *
     * @return HasOne<Checkout, $this>
     */
    public function checkout(): HasOne
    {
        return $this->hasOne(Checkout::class);
    }

    /**
     * Historique des statuts, du plus ancien au plus récent.
     *
     * @return HasMany<OrderStatusChange, $this>
     */
    public function history(): HasMany
    {
        return $this->hasMany(OrderStatusChange::class)->oldest('created_at')->oldest('id');
    }

    /**
     * Avis laissé par l'acheteur (« NOTER »).
     *
     * @return HasOne<Review, $this>
     */
    public function review(): HasOne
    {
        return $this->hasOne(Review::class);
    }

    /**
     * Litige éventuel (« DONNER »).
     *
     * @return HasOne<Dispute, $this>
     */
    public function dispute(): HasOne
    {
        return $this->hasOne(Dispute::class);
    }
}
