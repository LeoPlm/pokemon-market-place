<?php

/*
 * Déduction des noms français manquants (Base Set 2, Gym Heroes, Gym Challenge n'existent pas en français chez TCGdex).
 */

use App\Services\FrenchCardNames;

/**
 * Deux extensions : la première traduite (noms officiels), la seconde non.
 *
 * @param  list<array{0: string, 1: string, 2: string}>  $untranslated  [external_id, nom anglais, catégorie]
 * @return array<int, string|null> external_id => nom français déduit
 */
function deduceFrenchNames(array $untranslated): array
{
    $sets = [
        ['cards' => [
            ['external_id' => 'base1-4', 'name' => 'Charizard', 'category' => 'Pokemon'],
            ['external_id' => 'base1-91', 'name' => 'Bill', 'category' => 'Trainer'],
            ['external_id' => 'base5-4', 'name' => 'Dark Charizard', 'category' => 'Pokemon'],
            ['external_id' => 'basep-8', 'name' => 'Mew', 'category' => 'Pokemon'],
        ]],
        ['cards' => array_map(
            fn (array $card) => ['external_id' => $card[0], 'name' => $card[1], 'category' => $card[2]],
            $untranslated,
        )],
    ];

    // « Mew (FR) » : valeur de test, pour voir si le remplacement se déclenche à tort
    $official = [
        'base1-4' => 'Dracaufeu', 'base1-91' => 'Léo',
        'base5-4' => 'Dracaufeu obscur', 'basep-8' => 'Mew (FR)',
    ];

    $result = (new FrenchCardNames)->complete($sets, $official);

    return collect($result[1]['cards'])->pluck('name_fr', 'external_id')->all();
}

test('les noms officiels sont conservés', function () {
    $sets = [['cards' => [['external_id' => 'base1-4', 'name' => 'Charizard', 'category' => 'Pokemon']]]];

    $result = (new FrenchCardNames)->complete($sets, ['base1-4' => 'Dracaufeu']);

    expect($result[0]['cards'][0]['name_fr'])->toBe('Dracaufeu');
});

test('une réédition reprend le nom français de la carte d\'origine (Base Set 2)', function () {
    expect(deduceFrenchNames([
        ['base4-4', 'Charizard', 'Pokemon'],
        ['base4-91', 'Bill', 'Trainer'],
    ]))->toBe(['base4-4' => 'Dracaufeu', 'base4-91' => 'Léo']);
});

test('le Pokémon d\'un nom composé est traduit (Gym Heroes)', function () {
    expect(deduceFrenchNames([
        ['gym2-2', "Blaine's Charizard", 'Pokemon'],
        ['gym2-3', "Blaine's Dark Charizard", 'Pokemon'], // le nom le plus long d'abord
    ]))->toBe(['gym2-2' => "Blaine's Dracaufeu", 'gym2-3' => "Blaine's Dracaufeu obscur"]);
});

test('seul un mot entier est traduit : « Mew » n\'est pas remplacé dans « Mewtwo »', function () {
    expect(deduceFrenchNames([
        ['gym1-99', "Sabrina's Mewtwo", 'Pokemon'],
        ['gym1-98', "Sabrina's Mew", 'Pokemon'],
    ]))->toBe(['gym1-99' => null, 'gym1-98' => "Sabrina's Mew (FR)"]);
});

test('un dresseur ou une carte inconnue reste sans nom français', function () {
    expect(deduceFrenchNames([
        ['gym1-100', "Brock's Protection", 'Trainer'],
        ['basep-50', 'Celebi', 'Pokemon'],
    ]))->toBe(['gym1-100' => null, 'basep-50' => null]);
});
