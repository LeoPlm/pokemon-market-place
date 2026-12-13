<?php

/*
 * Accueil (n° 27), pages d'information et légales, erreurs (n° 35) et référencement (n° 48).
 */

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Set;
use Illuminate\Support\Facades\Route;

test('l\'accueil montre les extensions et les 4 dernières annonces disponibles', function () {
    $old = Listing::factory()->create(['created_at' => now()->subDays(10)]);
    $recent = Listing::factory()->count(4)->create();
    $hidden = Listing::factory()->create(['status' => ListingStatus::Hidden]);
    $set = Set::query()->firstOrFail();

    $response = $this->get(route('home'))->assertOk()->assertSee($set->url(), false);

    $recent->each(fn (Listing $listing) => $response->assertSee($listing->url(), false));
    $response->assertDontSee($old->url(), false)->assertDontSee($hidden->url(), false);
});

test('l\'accueil fonctionne sur une base vide', function () {
    $this->get(route('home'))->assertOk()->assertSee('Aucune annonce pour le moment');
});

test('les pages d\'information sont publiques et liées dans le footer', function (string $route, string $title) {
    $this->get(route($route))->assertOk()->assertSee($title);
    $this->get(route('home'))->assertSee(route($route), false);
})->with([
    ['how-it-works', 'Comment ça marche'],
    ['faq', 'Questions fréquentes'],
    ['legal.terms', 'Conditions générales d\'utilisation'],
    ['legal.sales', 'Conditions générales de vente'],
    ['legal.notice', 'Mentions légales'],
    ['legal.privacy', 'Confidentialité'],
]);

test('les frais et délais affichés viennent de la configuration', function () {
    config(['marketplace.fees.protection_fixed' => 90, 'marketplace.orders.shipping_deadline_days' => 9]);

    $this->get(route('legal.sales'))->assertSee('0,90')->assertSee('expédie sous 9 jours');
});

test('une page introuvable affiche l\'erreur en français', function () {
    $this->get('/nimporte-quoi')->assertNotFound()->assertSee('Page introuvable')->assertSee('Retour à l\'accueil', false);
});

test('chaque page d\'erreur s\'affiche sans détail technique', function (int $code, string $title) {
    config(['app.debug' => false]);
    Route::get('/erreur-test', fn () => abort($code, 'détail interne'));

    $this->get('/erreur-test')->assertStatus($code)->assertSee($title)->assertDontSee('détail interne');
})->with([[403, 'Accès refusé'], [419, 'Page expirée'], [429, 'Trop de demandes'], [500, 'Erreur du serveur'], [503, 'Site en maintenance']]);

test('le plan du site liste les annonces en vente et pas les autres', function () {
    $listing = Listing::factory()->create();
    $sold = Listing::factory()->create(['status' => ListingStatus::Sold]);

    $this->get(route('sitemap'))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml')
        ->assertSee($listing->url(), false)
        ->assertSee($listing->card->url(), false)
        ->assertDontSee($sold->url(), false);

    $this->get(route('robots'))->assertOk()->assertSee('Disallow: /admin')->assertSee(route('sitemap'), false);
});

test('une annonce a une description et une adresse canonique pour les moteurs de recherche', function () {
    $listing = Listing::factory()->create(['price' => 1999]);

    $this->get($listing->url())
        ->assertOk()
        ->assertSee('<link rel="canonical" href="'.$listing->url().'">', false)
        ->assertSee('property="og:title"', false)
        ->assertSee('name="description" content="'.e($listing->card->title()), false);
});
