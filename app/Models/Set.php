<?php

namespace App\Models;

use Database\Factories\SetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

/**
 * Entité Extension du MCD (table sets).
 */
class Set extends Model
{
    /** @use HasFactory<SetFactory> */
    use HasFactory;

    /** @var list<string> */
    protected $fillable = [
        'name',
        'name_fr',
        'slug',
        'released_at',
        'logo',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'released_at' => 'date',
        ];
    }

    /**
     * Nom affiché sur le site : le nom français s'il existe (« Set de Base »), sinon le nom anglais.
     */
    public function displayName(): string
    {
        return $this->name_fr ?? $this->name;
    }

    /**
     * Cartes de l'extension (« contenir »).
     *
     * @return HasMany<Card, $this>
     */
    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    /**
     * Annonces des cartes de l'extension (en passant par cards) : compte des annonces en vente par extension.
     *
     * @return HasManyThrough<Listing, Card, $this>
     */
    public function listings(): HasManyThrough
    {
        return $this->hasManyThrough(Listing::class, Card::class);
    }

    /**
     * Adresse publique de l'extension : /extensions/base-set.
     */
    public function url(): string
    {
        return route('catalog.set', $this);
    }

    /**
     * Le slug (et non l'id) identifie l'extension dans les adresses : /extensions/base-set.
     */
    public function getRouteKeyName(): string
    {
        return 'slug';
    }
}
