<?php

namespace App\Console\Commands;

use App\Enums\CardRarity;
use App\Services\CatalogImporter;
use App\Services\FrenchCardNames;
use App\Services\TcgdexClient;
use Illuminate\Console\Command;
use Illuminate\Http\Client\HttpClientException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\File;

/**
 * Importe le catalogue Gen 1 depuis l'API TCGdex, puis l'exporte en JSON pour le CatalogSeeder.
 * Relançable : une carte déjà importée est mise à jour, jamais dupliquée.
 */
class ImportCatalog extends Command
{
    protected $signature = 'catalog:import
        {--set=* : Limiter l\'import à certaines extensions (ex. --set=base1), sans export JSON}
        {--no-export : Ne pas réécrire le fichier JSON du seeder}';

    protected $description = 'Importe les extensions et cartes Gen 1 depuis l\'API TCGdex';

    /**
     * Les dépendances sont injectées par Laravel (conteneur de services).
     */
    public function handle(TcgdexClient $client, CatalogImporter $importer, FrenchCardNames $frenchNames): int
    {
        $setIds = $this->option('set') ?: config('catalog.sets');

        try {
            $sets = array_map(fn (string $setId) => $this->fetchSet($client, $setId), $setIds);
            $sets = $this->addFrenchNames($client, $frenchNames, $sets);
        } catch (HttpClientException $e) {
            // Rien n'a encore été écrit en base : on télécharge tout avant d'importer
            $this->error('Import annulé, l\'API TCGdex ne répond pas correctement : '.$e->getMessage());

            return self::FAILURE;
        }

        $result = $importer->import($sets);
        $this->info("{$result['sets']} extensions et {$result['cards']} cartes importées.");

        // On n'exporte que le catalogue complet : un import partiel écraserait le fichier du seeder
        if (! $this->option('set') && ! $this->option('no-export')) {
            $this->export($sets);
        }

        return self::SUCCESS;
    }

    /**
     * Télécharge une extension et le détail de chacune de ses cartes, au format de CatalogImporter.
     *
     * @return array<string, mixed>
     */
    private function fetchSet(TcgdexClient $client, string $setId): array
    {
        $set = $client->set($setId);
        $isPromoSet = in_array($setId, config('catalog.promo_sets'), true);

        $this->line("{$set['name']} ({$setId}) : ".count($set['cards']).' cartes');
        $bar = $this->output->createProgressBar(count($set['cards']));

        $cards = [];

        foreach ($set['cards'] as $summary) {
            // La liste courte n'a pas la rareté : il faut le détail de chaque carte
            $card = $client->card($summary['id']);
            $variants = $card['variants'] ?? [];

            $cards[] = [
                'external_id' => $card['id'],
                'name' => $card['name'],
                'category' => $card['category'] ?? null, // Pokemon, Trainer ou Energy : sert aux noms français

                'number' => $card['localId'],
                'rarity' => CardRarity::fromTcgdex(
                    $card['rarity'] ?? null,
                    holoOnly: ($variants['holo'] ?? false) && ! ($variants['normal'] ?? false),
                    isPromoSet: $isPromoSet,
                )?->value,
                // TCGdex donne l'adresse de base de l'image : on choisit la qualité et le format
                'image' => isset($card['image']) ? $card['image'].'/high.webp' : null,
            ];

            $bar->advance();
        }

        $bar->finish();
        $this->newLine();

        return [
            'external_id' => $set['id'],
            'name' => $set['name'],
            'released_at' => $set['releaseDate'] ?? null,
            'logo' => isset($set['logo']) ? $set['logo'].'.webp' : null,
            'cards' => $cards,
        ];
    }

    /**
     * Récupère les noms français officiels (listes courtes des extensions en français),
     * puis complète ceux qui manquent (voir FrenchCardNames).
     *
     * @param  list<array<string, mixed>>  $sets
     * @return list<array<string, mixed>>
     */
    private function addFrenchNames(TcgdexClient $client, FrenchCardNames $frenchNames, array $sets): array
    {
        $officialNames = [];

        foreach ($sets as &$set) {
            $frenchSet = $client->findSet($set['external_id'], 'fr');
            $set['name_fr'] = $frenchSet['name'] ?? null;

            foreach ($frenchSet['cards'] ?? [] as $card) {
                $officialNames[$card['id']] = $card['name'];
            }
        }
        unset($set);

        $sets = $frenchNames->complete($sets, $officialNames);

        // La catégorie ne servait qu'à la traduction : elle ne fait pas partie du catalogue exporté
        foreach ($sets as &$set) {
            $set['cards'] = array_map(fn (array $card) => Arr::except($card, 'category'), $set['cards']);
        }

        $translated = collect($sets)->flatMap(fn (array $set) => $set['cards'])->whereNotNull('name_fr')->count();
        $this->info("Noms français : {$translated} cartes (".count($officialNames).' noms officiels TCGdex).');

        return $sets;
    }

    /**
     * @param  list<array<string, mixed>>  $sets
     */
    private function export(array $sets): void
    {
        $path = config('catalog.export_path');

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode(
            ['source' => config('services.tcgdex.url'), 'sets' => $sets],
            JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR,
        )."\n");

        $this->info("Catalogue exporté dans {$path}");
    }
}
