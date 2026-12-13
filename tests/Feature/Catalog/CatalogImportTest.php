<?php

/*
 * Import du catalogue Gen 1 : l'API TCGdex est simulée avec Http::fake(),
 * les tests ne dépendent donc ni d'Internet ni de l'état de l'API.
 */

use App\Enums\CardRarity;
use App\Models\Card;
use App\Models\Set;
use Database\Seeders\CatalogSeeder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;

beforeEach(function () {
    config([
        'catalog.sets' => ['base1'],
        'catalog.export_path' => storage_path('framework/testing/catalog-test.json'),
    ]);

    File::delete(config('catalog.export_path'));
});

/**
 * Fausse API TCGdex : une extension de deux cartes, avec les données telles que TCGdex les renvoie.
 */
function fakeTcgdex(bool $frenchAvailable = true): void
{
    Http::fake([
        '*/en/sets/base1' => Http::response([
            'id' => 'base1',
            'name' => 'Base Set',
            'releaseDate' => '1999-01-09',
            'logo' => 'https://assets.tcgdex.net/en/base/base1/logo',
            'cards' => [
                ['id' => 'base1-4', 'localId' => '4', 'name' => 'Charizard'],
                ['id' => 'base1-58', 'localId' => '58', 'name' => 'Pikachu'],
            ],
        ]),
        // Liste française : seulement les noms (TCGdex renvoie 404 pour une extension non traduite)
        '*/fr/sets/base1' => $frenchAvailable
            ? Http::response([
                'id' => 'base1',
                'name' => 'Set de Base',
                'cards' => [
                    ['id' => 'base1-4', 'localId' => '4', 'name' => 'Dracaufeu'],
                    ['id' => 'base1-58', 'localId' => '58', 'name' => 'Pikachu'],
                ],
            ])
            : Http::response(['error' => 'not found'], 404),
        '*/en/cards/base1-4' => Http::response([
            'id' => 'base1-4', 'localId' => '4', 'name' => 'Charizard', 'category' => 'Pokemon', 'rarity' => 'Rare',
            'image' => 'https://assets.tcgdex.net/en/base/base1/4',
            'variants' => ['holo' => true, 'normal' => false],
        ]),
        '*/en/cards/base1-58' => Http::response([
            'id' => 'base1-58', 'localId' => '58', 'name' => 'Pikachu', 'category' => 'Pokemon', 'rarity' => 'Common',
            'image' => 'https://assets.tcgdex.net/en/base/base1/58',
            'variants' => ['holo' => false, 'normal' => true],
        ]),
    ]);
}

test('la commande importe les extensions et les cartes depuis l\'API', function () {
    fakeTcgdex();

    $this->artisan('catalog:import')->assertSuccessful();

    $set = Set::where('slug', 'base-set')->sole();
    $charizard = Card::where('external_id', 'base1-4')->sole();

    expect($set->name)->toBe('Base Set')
        ->and($set->released_at->toDateString())->toBe('1999-01-09')
        ->and($set->cards)->toHaveCount(2)
        ->and($charizard->number)->toBe('4')
        ->and($charizard->rarity)->toBe(CardRarity::RareHolo) // « Rare » + uniquement holo
        ->and($charizard->image)->toBe('https://assets.tcgdex.net/en/base/base1/4/high.webp');
});

test('l\'import récupère les noms français officiels', function () {
    fakeTcgdex();

    $this->artisan('catalog:import')->assertSuccessful();

    expect(Set::sole()->name_fr)->toBe('Set de Base')
        ->and(Card::where('external_id', 'base1-4')->value('name_fr'))->toBe('Dracaufeu')
        ->and(Card::where('external_id', 'base1-4')->sole()->displayName())->toBe('Dracaufeu');
});

test('une extension absente en français est importée sans nom français', function () {
    fakeTcgdex(frenchAvailable: false);

    $this->artisan('catalog:import')->assertSuccessful();

    expect(Set::sole()->name_fr)->toBeNull()
        ->and(Card::whereNotNull('name_fr')->count())->toBe(0)
        ->and(Card::where('external_id', 'base1-4')->sole()->displayName())->toBe('Charizard');
});

test('relancer l\'import met à jour sans créer de doublon', function () {
    fakeTcgdex();
    $this->artisan('catalog:import')->assertSuccessful();

    // Une donnée modifiée en base est remise à jour par le second import
    Card::where('external_id', 'base1-4')->update(['name' => 'Ancien nom']);

    $this->artisan('catalog:import')->assertSuccessful();

    expect(Set::count())->toBe(1)
        ->and(Card::count())->toBe(2)
        ->and(Card::where('external_id', 'base1-4')->value('name'))->toBe('Charizard');
});

test('si l\'API est en panne, rien n\'est importé', function () {
    Sleep::fake(); // pas de vraie attente entre les tentatives (retry)
    Http::fake(['*' => Http::response('Erreur', 500)]);

    $this->artisan('catalog:import')->assertFailed();

    expect(Card::count())->toBe(0)
        ->and(File::exists(config('catalog.export_path')))->toBeFalse();
});

test('l\'import exporte un fichier JSON que le seeder recharge sans appeler l\'API', function () {
    fakeTcgdex();
    $this->artisan('catalog:import')->assertSuccessful();

    expect(File::exists(config('catalog.export_path')))->toBeTrue();

    // Base vidée, puis seeder : aucune requête HTTP ne doit partir
    Card::query()->delete();
    Set::query()->delete();
    Http::fake(fn () => throw new RuntimeException('Le seeder ne doit pas appeler l\'API'));

    $this->seed(CatalogSeeder::class);

    expect(Card::count())->toBe(2)
        ->and(Card::where('external_id', 'base1-4')->value('rarity'))->toBe(CardRarity::RareHolo);
});

test('un import limité à une extension ne réécrit pas le fichier du seeder', function () {
    fakeTcgdex();

    $this->artisan('catalog:import', ['--set' => ['base1']])->assertSuccessful();

    expect(File::exists(config('catalog.export_path')))->toBeFalse();
});

test('le fichier versionné contient tout le catalogue Gen 1', function () {
    config(['catalog.export_path' => database_path('data/catalog-gen1.json')]);

    $this->seed(CatalogSeeder::class);

    expect(Set::count())->toBe(8)
        ->and(Card::count())->toBeGreaterThan(700)
        ->and(Card::where('external_id', 'base1-4')->value('name'))->toBe('Charizard')
        ->and(Card::whereNull('rarity')->count())->toBe(0);
});

test('les raretés TCGdex sont normalisées', function (?string $rarity, bool $holoOnly, bool $promo, ?CardRarity $expected) {
    expect(CardRarity::fromTcgdex($rarity, $holoOnly, $promo))->toBe($expected);
})->with([
    'Base Set : Rare holo' => ['Rare', true, false, CardRarity::RareHolo],
    'Base Set : Rare' => ['Rare', false, false, CardRarity::Rare],
    'Gym Heroes : Holo Rare' => ['Holo Rare', true, false, CardRarity::RareHolo],
    'Commune' => ['Common', false, false, CardRarity::Common],
    'Promo marquée Common' => ['Common', false, true, CardRarity::Promo],
    'Inconnue' => ['Secret', false, false, null],
]);
