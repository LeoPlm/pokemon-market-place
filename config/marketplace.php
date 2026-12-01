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

];
