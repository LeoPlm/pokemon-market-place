<?php

namespace Database\Seeders;

use App\Models\User;
// use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     * Les vraies données de démo (catalogue, annonces, commandes…) viendront avec la tâche « Données de démo ».
     */
    public function run(): void
    {
        $this->call(CatalogSeeder::class);

        // Compte de test vendeur (Stripe simulé actif) : permet de publier des annonces
        // avant que l'activation Stripe Connect existe (tâche n° 20)
        User::factory()->seller()->create([
            'username' => 'test',
            'email' => 'test@example.com',
        ]);
    }
}
