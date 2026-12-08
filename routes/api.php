<?php

use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Routes de l'API, préfixées par /api. Elles n'ont ni session ni protection CSRF (groupe « api »).
 * L'API REST v1 de l'application (tâche n° 36) viendra ici, sous le préfixe /api/v1.
 */

// Webhook Stripe (tâche n° 22, RG-20) : POST /api/webhooks/stripe.
// Pas de jeton CSRF possible, c'est Stripe qui appelle : la requête est authentifiée par sa signature
// (en-tête Stripe-Signature), vérifiée dans le contrôleur avec STRIPE_WEBHOOK_SECRET.
Route::post('webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');
