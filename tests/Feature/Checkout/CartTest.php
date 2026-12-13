<?php

/*
 * Panier en session et récapitulatif (tâche n° 21, US-05, RG-14 à RG-18).
 */

use App\Enums\ShippingMethod;
use App\Models\Listing;
use App\Models\User;
use App\Services\Cart;
use Livewire\Volt\Volt;

/** Annonce disponible d'un vendeur donné, avec un prix et un mode d'envoi fixés. */
function cartListing(User $seller, int $price, ShippingMethod $shipping = ShippingMethod::TrackedLetter): Listing
{
    return Listing::factory()->for($seller, 'seller')->create(['price' => $price, 'shipping_method' => $shipping]);
}

beforeEach(function () {
    $this->buyer = User::factory()->create([
        'first_name' => 'Jean', 'last_name' => 'Dupont', 'address' => '12 rue de la Paix',
        'postal_code' => '75002', 'city' => 'Paris', 'country' => 'FR',
    ]);
    $this->seller = User::factory()->seller()->create(['username' => 'sacha_92']);
});

test('un visiteur est renvoyé vers la connexion', function () {
    $this->get(route('cart'))->assertRedirect(route('login'));
});

test('un email non vérifié doit d\'abord être vérifié pour acheter (RG-01)', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('cart'))
        ->assertRedirect(route('verification.notice'));
});

test('un visiteur qui ajoute une carte au panier est invité à se connecter, puis revient sur l\'annonce', function () {
    $listing = cartListing($this->seller, 2_000);

    Volt::test('listings.show', ['listing' => $listing, 'slug' => $listing->slug()])
        ->call('addToCart')
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe($listing->url());
});

test('un acheteur ajoute une carte à son panier, une seule fois', function () {
    $listing = cartListing($this->seller, 2_000);
    $this->actingAs($this->buyer);

    Volt::test('listings.show', ['listing' => $listing, 'slug' => $listing->slug()])
        ->call('addToCart')
        ->call('addToCart')
        ->assertSee('Dans votre panier');

    expect(app(Cart::class)->ids())->toBe([$listing->id]);
});

test('on ne peut pas mettre sa propre annonce dans son panier (RG-18)', function () {
    $listing = cartListing($this->seller, 2_000);
    $this->actingAs($this->seller);

    Volt::test('listings.show', ['listing' => $listing, 'slug' => $listing->slug()])
        ->call('addToCart')
        ->assertForbidden();

    expect(app(Cart::class)->ids())->toBe([]);
});

test('une annonce réservée ou vendue ne peut pas être ajoutée au panier', function (string $state) {
    $listing = Listing::factory()->{$state}()->create();
    $this->actingAs($this->buyer);

    Volt::test('listings.show', ['listing' => $listing, 'slug' => $listing->slug()])
        ->call('addToCart')
        ->assertForbidden();
})->with(['reserved', 'sold']);

test('le panier regroupe les cartes par vendeur : une commande par vendeur (RG-18)', function () {
    $other = User::factory()->seller()->create(['username' => 'ondine_75']);
    $cart = app(Cart::class);
    $this->actingAs($this->buyer);

    foreach ([cartListing($this->seller, 2_000), cartListing($this->seller, 3_000), cartListing($other, 6_000)] as $listing) {
        $cart->add($listing);
    }

    $this->get(route('cart'))
        ->assertOk()
        ->assertSee('Mon panier')
        ->assertSee('3 cartes')
        ->assertSee('2 vendeurs')
        ->assertSee('Commande — sacha_92')
        ->assertSee('Commande — ondine_75');
});

test('le récapitulatif détaille sous-total, port une seule fois, frais de protection et total (RG-14 à RG-16)', function () {
    $cart = app(Cart::class);
    $cart->add(cartListing($this->seller, 2_000));
    $cart->add(cartListing($this->seller, 3_000));

    // 50 € de cartes : lettre suivie 2 € une seule fois, protection 0,70 € + 5 % = 3,20 €, total 55,20 €
    $this->actingAs($this->buyer)
        ->get(route('cart'))
        ->assertSeeInOrder(['Sous-total (2 cartes)', '50,00 €', 'Port — lettre suivie', '2,00 €', 'Protection acheteur', '3,20 €', 'Total', '55,20 €'])
        ->assertSee('Payer 55,20 €')
        ->assertSee('Jean Dupont')
        ->assertSee('75002 Paris, France');
});

test('au-delà de 100 € de cartes, le colis suivi assuré s\'applique au lot (RG-15)', function () {
    $cart = app(Cart::class);
    $cart->add(cartListing($this->seller, 6_000));
    $cart->add(cartListing($this->seller, 5_000));

    $this->actingAs($this->buyer)
        ->get(route('cart'))
        ->assertSee('Port — colis suivi assuré')
        ->assertSee('6,00 €');
});

test('une carte vendue entre-temps reste visible comme indisponible et ne compte plus dans le total', function () {
    $cart = app(Cart::class);
    $cart->add(cartListing($this->seller, 2_000));
    $cart->add(Listing::factory()->for($this->seller, 'seller')->sold()->create(['price' => 9_000]));

    $this->actingAs($this->buyer)
        ->get(route('cart'))
        ->assertSee('Plus disponible')
        ->assertSee('Sous-total (1 carte)');
});

test('on retire une carte du panier', function () {
    $listing = cartListing($this->seller, 2_000);
    app(Cart::class)->add($listing);
    $this->actingAs($this->buyer);

    Volt::test('cart.show')
        ->call('remove', $listing->id)
        ->assertSee('Votre panier est vide');

    expect(app(Cart::class)->ids())->toBe([]);
});

test('le formulaire d\'adresse s\'ouvre quand le profil n\'a pas d\'adresse', function () {
    app(Cart::class)->add(cartListing($this->seller, 2_000));
    $this->actingAs(User::factory()->create(['address' => null, 'city' => null, 'postal_code' => null]));

    Volt::test('cart.show')->assertSet('editingAddress', true);
});

test('le header affiche le nombre de cartes du panier', function () {
    app(Cart::class)->add(cartListing($this->seller, 2_000));

    $this->actingAs($this->buyer)->get(route('catalog.sets'))->assertSee('Panier (1)');
});
