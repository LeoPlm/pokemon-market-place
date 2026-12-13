<?php

/*
 * Layout public (tâche n° 10) : le header s'adapte au visiteur et à ses droits.
 */

use App\Models\Listing;
use App\Models\User;

test('un visiteur voit Connexion et Inscription, pas les liens de compte', function () {
    $this->get(route('home'))
        ->assertOk()
        ->assertSee(config('app.name'))
        ->assertSee(route('login'))
        ->assertSee(route('register'))
        ->assertSee(route('listings.create')) // vendre : il sera invité à se connecter
        ->assertDontSee(route('listings.mine'))
        ->assertDontSee('Se déconnecter');
});

test('un vendeur voit Vendre une carte, Mes annonces et son menu de compte', function () {
    $seller = User::factory()->seller()->create();

    $this->actingAs($seller)
        ->get(route('home'))
        ->assertOk()
        ->assertSee(route('listings.create'))
        ->assertSee(route('listings.mine'))
        ->assertSee($seller->username)
        ->assertSee('Se déconnecter')
        ->assertDontSee(route('register'));
});

test('un acheteur sans compte vendeur est conduit vers l\'activation de son compte vendeur', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('home'))
        ->assertSee(route('settings.seller'))
        ->assertDontSee(route('listings.create'))
        ->assertDontSee(route('listings.mine'));
});

test('un vendeur suspendu garde l\'accès à Mes annonces pour retirer les siennes', function () {
    $seller = User::factory()->seller()->suspended()->create();
    Listing::factory()->for($seller, 'seller')->create();

    $this->actingAs($seller)
        ->get(route('home'))
        ->assertDontSee(route('listings.create'))
        ->assertSee(route('listings.mine'));
});

test('le titre de la page reprend le nom du site', function () {
    $this->get(route('home'))->assertSee('<title>'.e(config('app.name')).'</title>', false);
});
