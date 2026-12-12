<?php

namespace App\Queries;

use App\Enums\CardCondition;
use App\Enums\CardRarity;
use App\Enums\Edition;
use App\Enums\Language;
use App\Enums\ListingStatus;
use App\Models\Listing;
use BackedEnum;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recherche d'annonces : texte, filtres et tri.
 * Reçoit les valeurs de l'URL : tout ce qui n'est pas dans une liste blanche est ignoré.
 */
class ListingSearch
{
    /**
     * Tris proposés : clé visible dans l'URL => [colonne, sens].
     * Liste blanche : le nom de colonne passé à orderBy vient d'ici, jamais de l'URL.
     */
    public const SORTS = [
        'recent' => ['created_at', 'desc'],
        'price_asc' => ['price', 'asc'],
        'price_desc' => ['price', 'desc'],
    ];

    /**
     * @param  array<int, mixed>  $sets  ids d'extensions
     * @param  array<int, mixed>  $rarities
     * @param  array<int, mixed>  $conditions
     * @param  array<int, mixed>  $editions
     * @param  array<int, mixed>  $languages
     */
    public function __construct(
        public string $text = '',
        public array $sets = [],
        public array $rarities = [],
        public array $conditions = [],
        public array $editions = [],
        public array $languages = [],
        public string $minPrice = '',
        public string $maxPrice = '',
        public bool $gradedOnly = false,
        public string $sort = 'recent',
    ) {}

    /**
     * @return Builder<Listing>
     */
    public function query(): Builder
    {
        // On initialise le Builder pour créer une nouvelle instance vierge
        $query = Listing::query()
            // Seules les annonces en vente : ni réservées, ni vendues, ni retirées, ni masquées
            ->where('status', ListingStatus::Available)
            // Tout ce qu'affiche la carte d'annonce, chargé à l'avance : 4 requêtes au total, pas 3 par carte
            ->with(['card.set', 'seller' => fn ($seller) => $seller->withRating(), 'photos' => fn ($photos) => $photos->where('position', 1)]);

        // Texte : nom de la carte ou de l'extension, en français ou en anglais (Card::scopeSearch)
        if (trim($this->text) !== '') {
            $query->whereHas('card', fn (Builder $card) => $card->search($this->text));
        }

        // Filtres sur la carte de référence (table cards)
        $sets = array_map('intval', array_filter($this->sets, 'is_numeric'));
        if ($sets !== []) {
            $query->whereHas('card', fn (Builder $card) => $card->whereIn('set_id', $sets));
        }

        $rarities = $this->allowed($this->rarities, CardRarity::class);
        if ($rarities !== []) {
            $query->whereHas('card', fn (Builder $card) => $card->whereIn('rarity', $rarities));
        }

        // Filtres sur l'exemplaire (table listings)
        $conditions = $this->allowed($this->conditions, CardCondition::class);
        if ($conditions !== []) {
            $query->whereIn('card_condition', $conditions);
        }

        $editions = $this->allowed($this->editions, Edition::class);
        if ($editions !== []) {
            $query->whereIn('edition', $editions);
        }

        $languages = $this->allowed($this->languages, Language::class);
        if ($languages !== []) {
            $query->whereIn('language', $languages);
        }

        if ($this->gradedOnly) {
            $query->where('is_graded', true);
        }

        // Prix saisis en euros, stockés en centimes (RG-09)
        if (is_numeric($this->minPrice)) {
            $query->where('price', '>=', (int) round((float) $this->minPrice * 100));
        }

        if (is_numeric($this->maxPrice)) {
            $query->where('price', '<=', (int) round((float) $this->maxPrice * 100));
        }

        // Tri : une clé inconnue retombe sur « plus récentes »
        [$column, $direction] = self::SORTS[$this->sort] ?? self::SORTS['recent'];

        // L'id en second critère départage deux annonces au même prix : l'ordre reste toujours le même,
        // sinon une annonce pourrait apparaître sur deux pages, ou sur aucune
        return $query->orderBy($column, $direction)->orderBy('id', $direction);
    }

    /**
     * Liste blanche : ne garde que les valeurs issues de l'enum.
     *
     * @param  array<int, mixed>  $values
     * @param  class-string<BackedEnum>  $enum
     * @return list<string>
     */
    private function allowed(array $values, string $enum): array
    {
        return array_values(array_filter(
            $values,
            fn ($value) => is_string($value) && $enum::tryFrom($value) !== null,
        ));
    }
}
