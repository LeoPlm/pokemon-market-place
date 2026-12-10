<?php

/*
 * Audit de sécurité (tâche n° 39) : protections transverses, détaillées dans docs/securite.md.
 * Les protections propres à une fonctionnalité sont testées avec elle (XSS des messages, signature du webhook,
 * Policies, uploads, liste blanche de la recherche…).
 */

use App\Http\Middleware\SecurityHeaders;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Support\Facades\Route;

test('les en-têtes de sécurité sont posés sur les pages, l\'API et les erreurs', function (string $uri) {
    $response = $this->get($uri);

    foreach (SecurityHeaders::HEADERS as $name => $value) {
        $response->assertHeader($name, $value);
    }

    $response->assertHeaderMissing('X-Powered-By');
})->with([
    'page publique' => '/',
    'API' => '/api/v1/sets',
    'page introuvable' => '/page-qui-n-existe-pas',
]);

test('toutes les routes web modifiant des données passent par la vérification CSRF', function () {
    expect(app('router')->getMiddlewareGroups()['web'])->toContain(ValidateCsrfToken::class);

    // Les routes POST, PUT, PATCH et DELETE hors du groupe web sont celles de l'API : jeton Bearer ou signature
    $unprotected = collect(Route::getRoutes()->getRoutes())
        ->filter(fn ($route) => array_intersect($route->methods(), ['POST', 'PUT', 'PATCH', 'DELETE']) !== [])
        ->reject(fn ($route) => in_array('web', $route->gatherMiddleware(), true))
        ->map(fn ($route) => $route->uri())
        ->values()
        ->all();

    expect($unprotected)->each->toStartWith('api/');
});

test('un utilisateur ne peut pas s\'attribuer un rôle, une suspension levée ou un compte vendeur (mass assignment)', function () {
    $user = User::factory()->create();

    $user->fill([
        'role' => 'admin',
        'suspended_at' => null,
        'stripe_account_id' => 'acct_pirate',
        'stripe_account_active' => true,
        'email_verified_at' => now(),
        'username' => 'nouveau_pseudo',
    ]);

    expect($user->isDirty('role'))->toBeFalse()
        ->and($user->isDirty('stripe_account_id'))->toBeFalse()
        ->and($user->isDirty('stripe_account_active'))->toBeFalse()
        ->and($user->isDirty('email_verified_at'))->toBeFalse()
        ->and($user->username)->toBe('nouveau_pseudo');
});

test('le mot de passe et le jeton « se souvenir de moi » ne sont jamais sérialisés', function () {
    $user = User::factory()->create();

    expect($user->toArray())->not->toHaveKeys(['password', 'remember_token']);
});

test('le statut et le vendeur d\'une annonce ne se remplissent pas depuis un formulaire', function () {
    $listing = new Listing;
    $listing->fill(['status' => 'sold', 'seller_id' => 1, 'order_id' => 1, 'checkout_id' => 1]);

    expect($listing->getAttributes())->not->toHaveKeys(['status', 'seller_id', 'order_id', 'checkout_id']);
});

test('les fichiers hors de public/ ne sont pas servis', function (string $path) {
    $this->get($path)->assertNotFound();
})->with(['/.env', '/composer.json', '/storage/logs/laravel.log', '/../.env']);
