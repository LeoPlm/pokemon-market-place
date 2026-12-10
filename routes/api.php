<?php

use App\Http\Controllers\Api\V1\CatalogController;
use App\Http\Controllers\Api\V1\ListingController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\TokenController;
use App\Http\Controllers\StripeWebhookController;
use Illuminate\Support\Facades\Route;

/*
 * Routes de l'API, préfixées par /api. Elles n'ont ni session ni protection CSRF (groupe « api ») :
 * l'API s'authentifie par jeton (en-tête Authorization: Bearer …), qu'un site tiers ne peut pas envoyer à
 * la place de l'utilisateur, contrairement à un cookie. Documentation : docs/api.md.
 */

// Webhook Stripe (tâche n° 22, RG-20) : POST /api/webhooks/stripe.
// Pas de jeton CSRF possible, c'est Stripe qui appelle : la requête est authentifiée par sa signature
// (en-tête Stripe-Signature), vérifiée dans le contrôleur avec STRIPE_WEBHOOK_SECRET.
Route::post('webhooks/stripe', StripeWebhookController::class)->name('webhooks.stripe');

// API REST v1 (tâche n° 36). Limite de débit « api » : par utilisateur connecté, sinon par adresse IP.
Route::prefix('v1')->name('api.v1.')->middleware('throttle:api')->group(function () {
    // Catalogue et annonces : publics, en lecture seule (US-01, US-02, US-03)
    Route::get('sets', [CatalogController::class, 'sets'])->name('sets.index');
    Route::get('sets/{set}', [CatalogController::class, 'set'])->name('sets.show');
    Route::get('cards', [CatalogController::class, 'cards'])->name('cards.index');
    Route::get('cards/{card}', [CatalogController::class, 'card'])->whereNumber('card')->name('cards.show');
    Route::get('listings', [ListingController::class, 'index'])->name('listings.index');
    Route::get('listings/{listing}', [ListingController::class, 'show'])->whereNumber('listing')->name('listings.show');

    // Jeton d'accès : limite plus stricte, par adresse IP, contre la force brute sur les mots de passe
    Route::post('tokens', [TokenController::class, 'store'])->middleware('throttle:api-login')->name('tokens.store');

    // Espace connecté : jeton Sanctum obligatoire (401 sinon)
    Route::middleware('auth:sanctum')->group(function () {
        Route::delete('tokens/current', [TokenController::class, 'destroy'])->name('tokens.destroy');
        Route::get('me', [TokenController::class, 'me'])->name('me');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::get('orders/{order}', [OrderController::class, 'show'])->whereNumber('order')->name('orders.show');
        Route::post('orders/{order}/ship', [OrderController::class, 'ship'])->whereNumber('order')->name('orders.ship');
        Route::post('orders/{order}/confirm-reception', [OrderController::class, 'confirmReception'])->whereNumber('order')->name('orders.confirm');
    });
});
