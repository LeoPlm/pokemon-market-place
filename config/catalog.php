<?php

/*
 * Catalogue de référence : cartes de 1ʳᵉ génération uniquement (périmètre d'AGENT.md).
 * Identifiants des extensions dans l'API TCGdex.
 */

return [

    'sets' => [
        'base1', // Base Set
        'base2', // Jungle
        'base3', // Fossil
        'base4', // Base Set 2
        'base5', // Team Rocket
        'gym1',  // Gym Heroes
        'gym2',  // Gym Challenge
        'basep', // Wizards Black Star Promos
    ],

    // Extension de promos : ses cartes reçoivent la rareté « Promo »
    'promo_sets' => ['basep'],

    // Copie versionnée du catalogue, lue par le CatalogSeeder (démo sans dépendre de l'API)
    'export_path' => database_path('data/catalog-gen1.json'),

];
