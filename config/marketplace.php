<?php

/*
 * Réglages métier de la place de marché. Les règles marquées « paramétrable » dans AGENT.md
 * (frais de protection, frais de port, seuil de signalements…) viendront ici avec leur tâche,
 * alimentées par le .env : jamais en dur dans le code.
 */

return [

    'listing_photos' => [
        // Disque de config/filesystems.php : « public » (dossier local, servi via storage:link)
        // aujourd'hui, « s3 » (MinIO, S3…) si l'équipe choisit un stockage objet. Le code ne change pas.
        'disk' => env('LISTING_PHOTOS_DISK', 'public'),

        // Plus grand côté de la photo stockée et de sa miniature, en pixels
        'max_size' => 1600,
        'thumbnail_size' => 400,

        // Qualité WebP (0 à 100)
        'quality' => 82,
    ],

    /*
     * Montants en centimes (entiers), lus par App\Services\OrderPricing : le seul endroit qui calcule de l'argent.
     */
    'fees' => [
        // RG-14 : frais de protection acheteur = part fixe + pourcentage du prix des cartes.
        // Le pourcentage est en points de base (500 = 5 %) pour rester en nombres entiers, sans float.
        'protection_fixed' => (int) env('PROTECTION_FEE_FIXED', 70),
        'protection_rate' => (int) env('PROTECTION_FEE_RATE', 500),
    ],

    'shipping' => [
        // RG-15 : frais de port forfaitaires, payés une fois par commande
        'rates' => [
            'tracked_letter' => (int) env('SHIPPING_TRACKED_LETTER', 200),
            'insured_parcel' => (int) env('SHIPPING_INSURED_PARCEL', 600),
        ],
        // RG-15 : au-delà de ce total de cartes, le colis suivi assuré est obligatoire (100 €)
        'insured_threshold' => (int) env('SHIPPING_INSURED_THRESHOLD', 10000),
    ],

];
