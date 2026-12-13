<?php

namespace App\Services;

use Illuminate\Support\Str;

/**
 * Complète les noms français du catalogue.
 *
 * TCGdex a les noms officiels français de Set de Base, Jungle, Fossile, Team Rocket et d'une partie des promos,
 * mais pas de Base Set 2, Gym Heroes ni Gym Challenge. Pour ces cartes :
 * 1. même nom anglais qu'une carte traduite → même nom français
 *    (Base Set 2 est une réédition : « Charizard » → « Dracaufeu ») ;
 * 2. sinon, pour un Pokémon, on traduit le nom du Pokémon dans le nom composé
 *    (« Blaine's Moltres » → « Blaine's Sulfura ») : le dresseur reste en anglais, faute de source sûre ;
 * 3. sinon (dresseurs, énergies inconnus), pas de nom français : la carte reste cherchable en anglais.
 */
class FrenchCardNames
{
    /**
     * @param  list<array<string, mixed>>  $sets  au format de CatalogImporter, cartes avec « category »
     * @param  array<string, string>  $officialNames  external_id → nom français officiel (TCGdex)
     * @return list<array<string, mixed>> les mêmes extensions, chaque carte avec « name_fr »
     */
    public function complete(array $sets, array $officialNames): array
    {
        $byEnglishName = [];   // tous les noms traduits : « Bill » → « Léo », « Charizard » → « Dracaufeu »
        $pokemonNames = [];    // seulement les Pokémon, pour la traduction dans un nom composé

        foreach ($sets as $set) {
            foreach ($set['cards'] as $card) {
                if (isset($officialNames[$card['external_id']])) {
                    $byEnglishName[$card['name']] = $officialNames[$card['external_id']];

                    if ($card['category'] === 'Pokemon') {
                        $pokemonNames[$card['name']] = $officialNames[$card['external_id']];
                    }
                }
            }
        }

        // Les noms les plus longs d'abord : « Dark Charizard » avant « Charizard »
        uksort($pokemonNames, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));

        foreach ($sets as &$set) {
            foreach ($set['cards'] as &$card) {
                $card['name_fr'] = $officialNames[$card['external_id']]
                    ?? $byEnglishName[$card['name']]
                    ?? ($card['category'] === 'Pokemon' ? $this->translatePokemon($card['name'], $pokemonNames) : null);
            }
        }

        return $sets;
    }

    /**
     * @param  array<string, string>  $pokemonNames
     */
    private function translatePokemon(string $name, array $pokemonNames): ?string
    {
        foreach ($pokemonNames as $english => $french) {
            // Mot entier uniquement : « Mew » ne doit pas être remplacé dans « Mewtwo »
            $pattern = '/(?<![\p{L}\p{N}])'.preg_quote($english, '/').'(?![\p{L}\p{N}])/u';

            if (preg_match($pattern, $name)) {
                return Str::squish(preg_replace($pattern, $french, $name, 1));
            }
        }

        return null;
    }
}
