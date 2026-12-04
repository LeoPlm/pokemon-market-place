<?php

/*
 * Fiche annonce (tâche n° 18, US-03) : visibilité, adresse canonique, informations, prix détaillé.
 */

use App\Enums\CardCondition;
use App\Enums\CardRarity;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ShippingMethod;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use App\Models\User;

beforeEach(function () {
    $set = Set::factory()->create(['name' => 'Base Set', 'name_fr' => 'Set de Base']);
    $this->card = Card::factory()->for($set)->create([
        'name' => 'Charizard', 'name_fr' => 'Dracaufeu', 'number' => '4', 'rarity' => CardRarity::RareHolo,
    ]);
    $this->seller = User::factory()->seller()->create(['username' => 'Sacha_92']);
});

test('l\'adresse de la fiche est lisible : id et slug de la carte', function () {
    $listing = Listing::factory()->for($this->card)->create();

    expect($listing->url())->toEndWith("/annonces/{$listing->id}-dracaufeu-set-de-base-4");
});

test('un visiteur voit une annonce disponible avec ses informations standardisées', function () {
    $listing = Listing::factory()->for($this->card)->for($this->seller, 'seller')->create([
        'card_condition' => CardCondition::VeryGood,
        'edition' => Edition::FirstEdition,
        'language' => Language::French,
        'price' => 25_000,
        'shipping_method' => ShippingMethod::InsuredParcel,
        'description' => 'Conservée en toploader.',
    ]);

    $this->get($listing->url())
        ->assertOk()
        ->assertSee('Dracaufeu — Set de Base 4')
        ->assertSee('Très bon état')
        ->assertSee('1ʳᵉ édition')
        ->assertSee('Français')
        ->assertSee('Rare holographique')
        ->assertSee('250,00 €')
        // Maquette : « + port 6,00 € (colis suivi assuré) + protection acheteur 13,20 € »
        ->assertSee('+ port 6,00 € (colis suivi assuré)')
        ->assertSee('+ protection acheteur 13,20 €')
        ->assertSee('Sacha_92')
        ->assertSee('Conservée en toploader.');
});

test('une carte gradée affiche l\'organisme et la note à la place de l\'état (RG-07)', function () {
    $listing = Listing::factory()->for($this->card)->graded()->create(['grading_company' => GradingCompany::Psa, 'grade' => 9.5]);

    $this->get($listing->url())->assertOk()->assertSee('PSA 9,5');
});

test('un mauvais slug redirige vers l\'adresse canonique (301)', function () {
    $listing = Listing::factory()->for($this->card)->create();

    $this->get("/annonces/{$listing->id}-pikachu")->assertMovedPermanently()->assertRedirect($listing->url());
});

test('une annonce inexistante donne une 404', function () {
    $this->get('/annonces/999-dracaufeu')->assertNotFound();
});

test('une annonce retirée ou masquée est introuvable pour le public (404)', function (string $state) {
    $listing = Listing::factory()->for($this->card)->{$state}()->create();

    $this->get($listing->url())->assertNotFound();
    $this->actingAs(User::factory()->create())->get($listing->url())->assertNotFound();
})->with(['withdrawn', 'hidden']);

test('le vendeur voit son annonce retirée, avec un message', function () {
    $listing = Listing::factory()->for($this->card)->for($this->seller, 'seller')->withdrawn()->create();

    $this->actingAs($this->seller)->get($listing->url())
        ->assertOk()
        ->assertSee('Vous avez retiré cette annonce de la vente');
});

test('un modérateur voit une annonce masquée', function () {
    $listing = Listing::factory()->for($this->card)->hidden()->create();

    $this->actingAs(User::factory()->moderator()->create())->get($listing->url())
        ->assertOk()
        ->assertSee('masquée par la modération');
});

test('une annonce vendue ou réservée reste visible, avec son statut', function (string $state, string $message) {
    $listing = Listing::factory()->for($this->card)->{$state}()->create();

    $this->get($listing->url())->assertOk()->assertSee($message);
})->with([
    ['sold', 'Cette carte a été vendue.'],
    ['reserved', 'en cours d\'achat par un autre membre'],
]);

test('le vendeur peut modifier son annonce depuis la fiche', function () {
    $listing = Listing::factory()->for($this->card)->for($this->seller, 'seller')->create();

    $this->actingAs($this->seller)->get($listing->url())
        ->assertSee('Modifier mon annonce')
        ->assertSee(route('listings.edit', $listing));

    $this->actingAs(User::factory()->create())->get($listing->url())->assertDontSee('Modifier mon annonce');
});

test('le nombre de ventes du vendeur est affiché', function () {
    $listing = Listing::factory()->for($this->card)->for($this->seller, 'seller')->create();
    Listing::factory()->count(2)->for($this->seller, 'seller')->sold()->create();

    $this->get($listing->url())->assertSee('2 ventes');
});

test('les autres annonces disponibles de la même carte sont proposées', function () {
    $listing = Listing::factory()->for($this->card)->create();
    $other = Listing::factory()->for($this->card)->create(['price' => 14_000]);
    Listing::factory()->for($this->card)->sold()->create(['price' => 99_900]);
    Listing::factory()->create(['price' => 77_700]); // une autre carte

    $this->get($listing->url())
        ->assertSee('Autres annonces de cette carte')
        ->assertSee('140,00 €')
        ->assertSee($other->url())
        ->assertDontSee('999,00 €')
        ->assertDontSee('777,00 €');
});

test('la description est échappée (XSS)', function () {
    $listing = Listing::factory()->for($this->card)->create(['description' => '<script>alert(1)</script>']);

    $this->get($listing->url())
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('les cartes de la recherche mènent à la fiche annonce', function () {
    $listing = Listing::factory()->for($this->card)->create();

    $this->get(route('search'))->assertSee($listing->url());
});
