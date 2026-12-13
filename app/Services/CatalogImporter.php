<?php

namespace App\Services;

use App\Models\Card;
use App\Models\Set;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Écrit le catalogue en base, sans doublons : relancer l'import met à jour les lignes existantes.
 * Utilisé par la commande catalog:import (données de l'API) et par le CatalogSeeder (fichier JSON).
 *
 * Format attendu (celui du fichier database/data/catalog-gen1.json) :
 * [['external_id' => 'base1', 'name' => 'Base Set', 'released_at' => '1999-01-09', 'logo' => '…',
 *   'cards' => [['external_id' => 'base1-4', 'name' => 'Charizard', 'number' => '4',
 *                'rarity' => 'Rare Holo', 'image' => '…'], …]], …]
 */
class CatalogImporter
{
    /**
     * @param  list<array<string, mixed>>  $sets
     * @return array{sets: int, cards: int}
     */
    public function import(array $sets): array
    {
        $cardCount = 0;

        foreach ($sets as $data) {
            // Une transaction par extension : soit toute l'extension est écrite, soit rien
            DB::transaction(function () use ($data, &$cardCount) {
                // L'extension est retrouvée par son slug (le MCD n'a pas d'identifiant externe pour elle)
                $set = Set::updateOrCreate(
                    ['slug' => Str::slug($data['name'])],
                    [
                        'name' => $data['name'],
                        'name_fr' => $data['name_fr'] ?? null,
                        'released_at' => $data['released_at'],
                        'logo' => $data['logo'],
                    ],
                );

                $rows = array_map(fn (array $card) => [
                    'set_id' => $set->id,
                    'external_id' => $card['external_id'],
                    'name' => $card['name'],
                    'name_fr' => $card['name_fr'] ?? null,
                    'number' => $card['number'],
                    'rarity' => $card['rarity'],
                    'image' => $card['image'],
                ], $data['cards']);

                // Upsert : INSERT, ou UPDATE si l'external_id existe déjà. Une seule requête par extension.
                Card::upsert($rows, uniqueBy: ['external_id'], update: ['set_id', 'name', 'name_fr', 'number', 'rarity', 'image']);

                $cardCount += count($rows);
            });
        }

        return ['sets' => count($sets), 'cards' => $cardCount];
    }
}
