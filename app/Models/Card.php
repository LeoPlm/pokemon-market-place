<?php

namespace App\Models;

use App\Enums\CardRarity;
use Database\Factories\CardFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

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
     * Titre complet affiché sur les annonces : « Dracaufeu — Set de Base 4 ». L'extension doit être chargée.
     */
    public function title(): string
    {
        return $this->displayName().' — '.$this->set->displayName().' '.$this->number;
    }

    /**
     * Partie lisible de l'adresse : « dracaufeu-4 ». Le numéro (unique dans l'extension) retrouve la carte,
     * le nom n'est là que pour les humains et les moteurs de recherche.
     */
    public function slug(): string
    {
        return Str::slug($this->displayName().' '.$this->number);
    }

    /**
     * Adresse publique de la carte de référence : /extensions/base-set/dracaufeu-4. L'extension doit être chargée.
     */
    public function url(): string
    {
        return route('catalog.card', ['set' => $this->set, 'slug' => $this->slug()]);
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
     * Recherche texte (scope Eloquent, appelé avec Card::query()->search('…')) : chaque mot tapé doit se
     * retrouver dans le nom de la carte ou de son extension, en français ou en anglais.
     * « dracaufeu set de base » et « charizard base » trouvent la même carte.
     * Partagée par l'autocomplétion de la création d'annonce et par la page de recherche.
     *
     * @param  Builder<Card>  $query
     */
    public function scopeSearch(Builder $query, string $text): void
    {
        $words = preg_split('/\s+/', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        foreach ($words as $word) {
            // % et _ sont des jokers en SQL : on les échappe pour chercher le caractère lui-même.
            // La valeur passe en paramètre lié (binding) : jamais concaténée dans le SQL.
            $like = '%'.addcslashes($word, '%_\\').'%';

            $query->where(fn (Builder $card) => $card
                ->where('name', 'like', $like)
                ->orWhere('name_fr', 'like', $like)
                ->orWhereHas('set', fn (Builder $set) => $set
                    ->where('name', 'like', $like)
                    ->orWhere('name_fr', 'like', $like)));
        }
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
