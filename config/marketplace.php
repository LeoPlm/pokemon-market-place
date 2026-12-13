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

    'checkout' => [
        // RG-19 : durée de réservation des annonces pendant le paiement, en minutes.
        // C'est aussi la durée de vie de la page de paiement Stripe, qui impose au moins 30 minutes.
        'reservation_minutes' => max(30, (int) env('CHECKOUT_RESERVATION_MINUTES', 30)),

        // Marge avant de libérer une réservation expirée : laisse au webhook d'un paiement validé à la dernière
        // seconde le temps d'arriver (Stripe l'envoie en général en quelques secondes).
        'release_grace_minutes' => (int) env('CHECKOUT_RELEASE_GRACE_MINUTES', 5),

        // Devise des paiements Stripe
        'currency' => 'eur',

        // Pays de livraison proposés (code ISO 3166-1 => nom). Frais de port forfaitaires (RG-15) : on reste
        // sur la France et ses voisins francophones de la zone euro, où ces tarifs ont un sens.
        'shipping_countries' => [
            'FR' => 'France',
            'BE' => 'Belgique',
            'LU' => 'Luxembourg',
            'MC' => 'Monaco',
        ],
    ],

    'orders' => [
        // RG-21 : délai d'expédition du vendeur, en jours. Passé ce délai : annulation et remboursement intégral
        'shipping_deadline_days' => (int) env('ORDER_SHIPPING_DEADLINE_DAYS', 5),

        // RG-23 : sans action de l'acheteur, la réception est confirmée automatiquement ce nombre de jours
        // après l'expédition (sauf litige ouvert, RG-25)
        'auto_confirm_days' => (int) env('ORDER_AUTO_CONFIRM_DAYS', 7),
    ],

    'messages' => [
        // RG-31 : longueur maximale d'un message
        'max_length' => 2000,

        // Anti-spam : nombre de messages qu'un utilisateur peut envoyer par minute
        'per_minute' => (int) env('MESSAGES_PER_MINUTE', 10),

        // Email de notification si un message reste non lu après ce délai, en minutes
        'notify_after_minutes' => (int) env('MESSAGES_NOTIFY_AFTER_MINUTES', 10),
    ],

    'reviews' => [
        // RG-28 : l'acheteur peut noter le vendeur pendant ce nombre de jours après la fin de la commande
        'window_days' => (int) env('REVIEW_WINDOW_DAYS', 14),
        'max_length' => 500,
    ],

    'comments' => [
        // RG-30 : longueur maximale d'un commentaire, et anti-spam (commentaires par minute et par utilisateur)
        'max_length' => 500,
        'per_minute' => (int) env('COMMENTS_PER_MINUTE', 5),
    ],

    'reports' => [
        // RG-13 : au-delà de ce nombre de signalements distincts, l'annonce est masquée automatiquement
        'auto_hide_above' => (int) env('REPORTS_AUTO_HIDE_ABOVE', 3),

        // Anti-abus : signalements envoyés par heure et par utilisateur
        'per_hour' => (int) env('REPORTS_PER_HOUR', 10),

        // Motifs proposés (US-12) : liste blanche du formulaire
        'reasons' => ['Contrefaçon', 'Photos trompeuses', 'Arnaque suspectée', 'Propos injurieux ou haineux', 'Contenu inapproprié ou hors sujet', 'Autre'],
    ],

    'disputes' => [
        // Photos jointes à un litige (US-08) : même format que les photos d'annonce (RG-08)
        'max_photos' => 4,
    ],

    'support' => [
        // RG-27 : adresse email du SAV, affichée sur le site ; les réclamations du formulaire y sont envoyées
        'email' => env('SUPPORT_EMAIL') ?: 'sav@pokemarket.test',
    ],

    'legal' => [
        // Mentions légales : éditeur et hébergeur affichés sur le site
        'editor' => env('LEGAL_EDITOR') ?: 'Léo et José, étudiants en 3ᵉ année Ingénierie du Web',
        'host' => env('LEGAL_HOST') ?: 'Serveur privé virtuel (VPS) situé à Paris, France',
    ],

    'demo' => [
        // Données de démo (DemoSeeder). Mot de passe commun aux comptes de démo. Vide en production : un mot de
        // passe aléatoire est généré et affiché une seule fois
        'password' => env('DEMO_PASSWORD'),

        // Compte Stripe Express de test, déjà activé (acct_…), donné au vendeur principal : les versements et
        // remboursements des commandes de démo fonctionnent alors réellement, en mode test
        'stripe_account' => env('DEMO_STRIPE_ACCOUNT'),
    ],

    'api' => [
        // API REST v1 (tâche n° 36) : requêtes par minute, par utilisateur connecté ou par adresse IP
        'per_minute' => (int) env('API_PER_MINUTE', 60),

        // Création d'un jeton (email + mot de passe) : tentatives par minute et par adresse IP (force brute)
        'login_per_minute' => (int) env('API_LOGIN_PER_MINUTE', 5),

        // Taille de page des listes paginées (?per_page=) : valeur par défaut et maximum
        'per_page' => 20,
        'max_per_page' => 50,
    ],

];
