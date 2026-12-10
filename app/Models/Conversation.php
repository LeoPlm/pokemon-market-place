<?php

namespace App\Models;

use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Entité Conversation du MCD (table conversations).
 * Participants : l'acheteur potentiel (buyer) et le vendeur de l'annonce (listing->seller).
 */
class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    /**
     * Annonce concernée (« OUVRIR »).
     *
     * @return BelongsTo<Listing, $this>
     */
    public function listing(): BelongsTo
    {
        return $this->belongsTo(Listing::class);
    }

    /**
     * Acheteur potentiel qui a ouvert la conversation (« Initier »).
     *
     * @return BelongsTo<User, $this>
     */
    public function buyer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'buyer_id');
    }

    /**
     * Messages, du plus ancien au plus récent (« AVOIR »).
     *
     * @return HasMany<Message, $this>
     */
    public function messages(): HasMany
    {
        return $this->hasMany(Message::class)->oldest();
    }

    /**
     * Dernier message, pour l'aperçu dans la liste des conversations.
     *
     * @return HasOne<Message, $this>
     */
    public function latestMessage(): HasOne
    {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    /**
     * Les conversations où cet utilisateur est participant : acheteur, ou vendeur de l'annonce.
     *
     * @param  Builder<Conversation>  $query
     */
    public function scopeInvolving(Builder $query, User $user): void
    {
        $query->where(fn (Builder $q) => $q
            ->where('buyer_id', $user->id)
            ->orWhereHas('listing', fn (Builder $listing) => $listing->where('seller_id', $user->id)));
    }

    /**
     * L'autre participant de la conversation, vu par $user.
     */
    public function otherParticipant(User $user): User
    {
        return $this->buyer_id === $user->id ? $this->listing->seller : $this->buyer;
    }
}
