<?php

/*
 * « Mes annonces » (tâche n° 17) : liste du vendeur, filtre par statut, retrait et remise en vente.
 */

use App\Enums\ListingStatus;
use App\Models\Card;
use App\Models\Listing;
use App\Models\User;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seller = User::factory()->seller()->create();
});

// --- Accès et liste ---

test('un visiteur est renvoyé vers la connexion', function () {
    $this->get(route('listings.mine'))->assertRedirect(route('login'));
});

test('le vendeur ne voit que ses propres annonces', function () {
    Listing::factory()->for($this->seller, 'seller')->for(Card::factory()->state(['name' => 'Charizard']))->create();
    Listing::factory()->for(Card::factory()->state(['name' => 'Blastoise']))->create(); // d'un autre vendeur

    $this->actingAs($this->seller)
        ->get(route('listings.mine'))
        ->assertOk()
        ->assertSee('Charizard')
        ->assertDontSee('Blastoise');
});

test('le filtre par statut ne garde que les annonces de ce statut', function () {
    $this->actingAs($this->seller);
    $available = Listing::factory()->for($this->seller, 'seller')->create();
    $withdrawn = Listing::factory()->for($this->seller, 'seller')->withdrawn()->create();

    $component = Volt::test('listings.mine');

    expect($component->set('status', 'withdrawn')->get('listings')->pluck('id')->all())->toBe([$withdrawn->id])
        ->and($component->set('status', '')->get('listings'))->toHaveCount(2)
        // Liste blanche : une valeur inconnue (URL trafiquée) n'est jamais passée telle quelle à la requête
        ->and($component->set('status', 'nimporte quoi')->get('listings'))->toHaveCount(2)
        ->and($component->get('counts')->all())->toEqual(['available' => 1, 'withdrawn' => 1]);
});

// --- Retirer (disponible → retirée) ---

test('retirer une annonce disponible', function () {
    $this->actingAs($this->seller);
    $listing = Listing::factory()->for($this->seller, 'seller')->create();

    Volt::test('listings.mine')
        ->call('withdraw', $listing->id)
        ->assertSet('noticeIsError', false);

    expect($listing->refresh()->status)->toBe(ListingStatus::Withdrawn);
});

test('impossible de retirer l\'annonce d\'un autre vendeur', function () {
    $this->actingAs($this->seller);
    $listing = Listing::factory()->create();

    Volt::test('listings.mine')->call('withdraw', $listing->id)->assertForbidden();

    expect($listing->refresh()->status)->toBe(ListingStatus::Available);
});

test('impossible de retirer une annonce réservée ou vendue (RG-10)', function (string $state) {
    $this->actingAs($this->seller);
    $listing = Listing::factory()->for($this->seller, 'seller')->{$state}()->create();

    Volt::test('listings.mine')->call('withdraw', $listing->id)->assertForbidden();

    expect($listing->refresh()->status)->not->toBe(ListingStatus::Withdrawn);
})->with(['reserved', 'sold', 'hidden']);

// --- Remettre en vente (retirée → disponible) ---

test('remettre en vente une annonce retirée', function () {
    $this->actingAs($this->seller);
    $listing = Listing::factory()->for($this->seller, 'seller')->withdrawn()->create();

    Volt::test('listings.mine')->call('republish', $listing->id);

    expect($listing->refresh()->status)->toBe(ListingStatus::Available);
});

test('sans le droit de publier, on ne remet pas en vente (RG-02)', function () {
    $seller = User::factory()->seller()->suspended()->create();
    $listing = Listing::factory()->for($seller, 'seller')->withdrawn()->create();
    $this->actingAs($seller);

    Volt::test('listings.mine')->call('republish', $listing->id)->assertForbidden();

    expect($listing->refresh()->status)->toBe(ListingStatus::Withdrawn);
});

test('une annonce masquée par la modération ne se remet pas en vente par le vendeur', function () {
    $this->actingAs($this->seller);
    $listing = Listing::factory()->for($this->seller, 'seller')->hidden()->create();

    Volt::test('listings.mine')->call('republish', $listing->id)->assertForbidden();

    expect($listing->refresh()->status)->toBe(ListingStatus::Hidden);
});
