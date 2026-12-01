<?php

namespace App\Models;

use App\Enums\CardRarity;
use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Entité Carte du MCD : carte de référence du catalogue (table cards).
 */
class Card extends Model
{
    /** @use HasFactory<CardFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'set_id',
        'name',
        'name_fr',
        'number',
        'rarity',
        'image',
        'external_id',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rarity' => CardRarity::class,
        ];
    }

    /**
     * Nom affiché sur le site : le nom français s'il existe, sinon le nom anglais.
     */
    public function displayName(): string
    {
        return $this->name_fr ?? $this->name;
    }

    /**
     * Image de la carte : « high » (grande, pour l'agrandissement) ou « low » (petite, pour les listes).
     * TCGdex sert les deux tailles à la même adresse, seul le dernier segment change.
     */
    public function imageUrl(string $quality = 'high'): ?string
    {
        return $this->image ? str_replace('/high.webp', "/{$quality}.webp", $this->image) : null;
    }

    /**
     * Extension de la carte (« contenir »).
     *
     * @return BelongsTo<Set, $this>
     */
    public function set(): BelongsTo
    {
        return $this->belongsTo(Set::class);
    }

    /**
     * Annonces de cet exemplaire de référence (« Vendre »).
     *
     * @return HasMany<Listing, $this>
     */
    public function listings(): HasMany
    {
        return $this->hasMany(Listing::class);
    }
}
