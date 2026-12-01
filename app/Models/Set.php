<?php

namespace App\Models;

use Database\Factories\SetFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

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
}
