<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'token' => env('POSTMARK_TOKEN'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'resend' => [
        'key' => env('RESEND_KEY'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // Catalogue de cartes : API publique TCGdex (gratuite, sans clé). La langue (en, fr) est ajoutée par le client.
    'tcgdex' => [
        'url' => env('TCGDEX_URL', 'https://api.tcgdex.net/v2'),
        'timeout' => env('TCGDEX_TIMEOUT', 15),
    ],

    // Paiement : Stripe Connect en mode test. Les clés viennent uniquement du .env (jamais du dépôt, AGENT.md §8).
    'stripe' => [
        'key' => env('STRIPE_KEY'),                       // clé publique pk_test_…
        'secret' => env('STRIPE_SECRET'),                 // clé secrète sk_test_… : côté serveur uniquement
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'), // whsec_… : vérification de signature (tâche n° 22)
        'connect_country' => env('STRIPE_CONNECT_COUNTRY', 'FR'), // pays des comptes vendeurs
    ],
];
