<?php

namespace Database\Seeders;

use App\Services\CatalogImporter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

/**
 * Charge le catalogue Gen 1 depuis le fichier JSON versionné, sans appeler l'API :
 * la démo de soutenance ne dépend pas d'un service extérieur.
 * Le fichier est produit par « php artisan catalog:import ».
 */
class CatalogSeeder extends Seeder
{
    public function run(CatalogImporter $importer): void
    {
        $path = config('catalog.export_path');

        if (! File::exists($path)) {
            $this->command->warn("Catalogue absent ({$path}) : lancez d'abord php artisan catalog:import.");

            return;
        }

        $catalog = json_decode(File::get($path), true, flags: JSON_THROW_ON_ERROR);
        $result = $importer->import($catalog['sets']);

        $this->command->info("Catalogue : {$result['sets']} extensions, {$result['cards']} cartes.");
    }
}
