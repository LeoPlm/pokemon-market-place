<?php

/*
 * Requête de recherche d'annonces (tâche n° 19) : filtres, tri, liste blanche.
 */

use App\Enums\CardCondition;
use App\Enums\CardRarity;
use App\Enums\Edition;
use App\Enums\Language;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use App\Queries\ListingSearch;

/**
 * Les ids des annonces trouvées, dans l'ordre du tri.
 *
 * @return list<int>
 */
function searchIds(ListingSearch $search): array
{
    return $search->query()->pluck('id')->all();
}

beforeEach(function () {
    $this->baseSet = Set::factory()->create(['name' => 'Base Set', 'name_fr' => 'Set de Base']);
    $this->jungle = Set::factory()->create(['name' => 'Jungle', 'name_fr' => 'Jungle']);
    $this->charizard = Card::factory()->for($this->baseSet)
        ->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu', 'rarity' => CardRarity::RareHolo]);
    $this->pikachu = Card::factory()->for($this->jungle)
        ->create(['name' => 'Pikachu', 'name_fr' => 'Pikachu', 'rarity' => CardRarity::Common]);
});

test('seules les annonces disponibles sont trouvées', function () {
    $available = Listing::factory()->create();
    Listing::factory()->reserved()->create();
    Listing::factory()->sold()->create();
    Listing::factory()->withdrawn()->create();
    Listing::factory()->hidden()->create();

    expect(searchIds(new ListingSearch))->toBe([$available->id]);
});

test('le texte cherche le nom et l\'extension, en français ou en anglais', function (string $text) {
    $charizard = Listing::factory()->for($this->charizard)->create();
    Listing::factory()->for($this->pikachu)->create();

    expect(searchIds(new ListingSearch(text: $text)))->toBe([$charizard->id]);
})->with(['dracaufeu', 'Charizard', 'dracaufeu set de base', 'charizard base']);

test('filtrer par extension et par rareté (carte de référence)', function () {
    $charizard = Listing::factory()->for($this->charizard)->create();
    $pikachu = Listing::factory()->for($this->pikachu)->create();

    expect(searchIds(new ListingSearch(sets: [(string) $this->jungle->id])))->toBe([$pikachu->id])
        ->and(searchIds(new ListingSearch(rarities: ['Rare Holo'])))->toBe([$charizard->id]);
});

test('filtrer par état, édition, langue et cartes gradées (exemplaire)', function () {
    $veryGood = Listing::factory()->create([
        'card_condition' => CardCondition::VeryGood, 'edition' => Edition::FirstEdition, 'language' => Language::French,
    ]);
    $damaged = Listing::factory()->create([
        'card_condition' => CardCondition::Damaged, 'edition' => Edition::Unlimited, 'language' => Language::Japanese,
    ]);
    $graded = Listing::factory()->graded()->create(['edition' => Edition::Unlimited, 'language' => Language::English]);

    expect(searchIds(new ListingSearch(conditions: ['very_good', 'damaged'])))->toEqualCanonicalizing([$veryGood->id, $damaged->id])
        ->and(searchIds(new ListingSearch(editions: ['first_edition'])))->toBe([$veryGood->id])
        ->and(searchIds(new ListingSearch(languages: ['ja'])))->toBe([$damaged->id])
        ->and(searchIds(new ListingSearch(gradedOnly: true)))->toBe([$graded->id]);
});

test('le prix se filtre en euros, bornes comprises (stocké en centimes)', function () {
    $cheap = Listing::factory()->create(['price' => 1000]);  // 10,00 €
    $middle = Listing::factory()->create(['price' => 2550]); // 25,50 €
    Listing::factory()->create(['price' => 5001]);           // 50,01 €

    expect(searchIds(new ListingSearch(minPrice: '10', maxPrice: '50', sort: 'price_asc')))->toBe([$cheap->id, $middle->id])
        ->and(searchIds(new ListingSearch(minPrice: '25.51')))->not->toContain($middle->id);
});

test('les trois tris', function () {
    $old = Listing::factory()->create(['price' => 2000, 'created_at' => now()->subDays(2)]);
    $new = Listing::factory()->create(['price' => 1000, 'created_at' => now()]);
    $mid = Listing::factory()->create(['price' => 3000, 'created_at' => now()->subDay()]);

    expect(searchIds(new ListingSearch(sort: 'recent')))->toBe([$new->id, $mid->id, $old->id])
        ->and(searchIds(new ListingSearch(sort: 'price_asc')))->toBe([$new->id, $old->id, $mid->id])
        ->and(searchIds(new ListingSearch(sort: 'price_desc')))->toBe([$mid->id, $old->id, $new->id]);
});

test('liste blanche : les valeurs inconnues sont ignorées, jamais envoyées à la base', function () {
    $listing = Listing::factory()->create();

    $search = new ListingSearch(
        sets: ['abc', ['tableau']],
        rarities: ['Mythique'],
        conditions: ['parfait', "'; DROP TABLE listings; --"],
        minPrice: 'abc',
        sort: 'price; DROP TABLE listings',
    );

    expect(searchIds($search))->toBe([$listing->id]);
});

test('les jokers SQL tapés dans le texte sont cherchés tels quels', function () {
    Listing::factory()->for($this->charizard)->create();

    expect(searchIds(new ListingSearch(text: '%')))->toBe([]);
});
