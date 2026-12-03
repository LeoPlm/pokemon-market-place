<?php

/*
 * Page de recherche (tâche n° 19) : publique, filtres dans l'URL, étiquettes, pagination.
 * La requête elle-même (filtres, tri, liste blanche) est testée dans ListingSearchTest.
 */

use App\Enums\CardCondition;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->baseSet = Set::factory()->create(['name' => 'Base Set', 'name_fr' => 'Set de Base']);
    $this->charizard = Card::factory()->for($this->baseSet)->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu']);
    $this->pikachu = Card::factory()->for($this->baseSet)->create(['name' => 'Pikachu', 'name_fr' => 'Pikachu']);
});

test('un visiteur cherche une carte depuis l\'adresse (?q=)', function () {
    Listing::factory()->for($this->charizard)->create();
    Listing::factory()->for($this->pikachu)->create();

    $this->get(route('search', ['q' => 'dracaufeu']))
        ->assertOk()
        ->assertSee('1 annonce pour « dracaufeu »')
        ->assertSee('Dracaufeu — Set de Base')
        ->assertDontSee('Pikachu — Set de Base');
});

test('les filtres de l\'adresse sont appliqués au chargement de la page', function () {
    Listing::factory()->for($this->charizard)->create(['card_condition' => CardCondition::LikeNew]);
    Listing::factory()->for($this->pikachu)->create(['card_condition' => CardCondition::Damaged]);

    $this->get(route('search', ['etats' => ['like_new']]))
        ->assertSee('1 annonce')
        ->assertSee('Dracaufeu — Set de Base')
        ->assertDontSee('Pikachu — Set de Base');
});

test('une adresse trafiquée ne provoque pas d\'erreur : les valeurs inconnues sont ignorées', function () {
    Listing::factory()->for($this->charizard)->create();

    $this->get('/recherche?etats[]=parfait&tri=price;DROP TABLE listings&prix_min=abc&extensions[]=x&raretes[]=Mythique')
        ->assertOk()
        ->assertSee('1 annonce');
});

test('le texte cherché est affiché échappé, jamais interprété (XSS)', function () {
    $this->get(route('search', ['q' => '<script>alert(1)</script>']))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;', false);
});

test('chaque filtre actif devient une étiquette qu\'un clic retire', function () {
    $component = Volt::test('listings.search')
        ->set('conditions', ['very_good', 'parfait'])
        ->set('sets', [(string) $this->baseSet->id])
        ->set('gradedOnly', true);

    // « parfait » n'est pas un état : pas d'étiquette
    expect(collect($component->get('activeFilters'))->pluck('label')->all())
        ->toBe(['Set de Base', 'Très bon état', 'Cartes gradées']);

    $component->call('removeFilter', 'conditions', 'very_good')
        ->assertSet('conditions', ['parfait'])
        ->call('removeFilter', 'gradedOnly')
        ->assertSet('gradedOnly', false);
});

test('removeFilter ignore une propriété hors liste blanche', function () {
    Volt::test('listings.search')
        ->set('sort', 'price_asc')
        ->call('removeFilter', 'sort')
        ->assertSet('sort', 'price_asc');
});

test('réinitialiser vide les filtres mais garde le texte et le tri', function () {
    Volt::test('listings.search')
        ->set('q', 'dracaufeu')
        ->set('sort', 'price_desc')
        ->set('conditions', ['good'])
        ->set('minPrice', '10')
        ->call('resetFilters')
        ->assertSet('conditions', [])
        ->assertSet('minPrice', '')
        ->assertSet('q', 'dracaufeu')
        ->assertSet('sort', 'price_desc');
});

test('changer un filtre ramène à la première page', function () {
    Listing::factory()->for($this->charizard)->count(13)->create(); // 12 par page : 2 pages

    Volt::test('listings.search')
        ->call('gotoPage', 2)
        ->assertSet('paginators.page', 2)
        ->set('editions', ['unlimited'])
        ->assertSet('paginators.page', 1);
});

test('la recherche du header et de l\'accueil mène à cette page', function () {
    $this->get(route('home'))
        ->assertSee('action="'.route('search').'"', false)
        ->assertSee('name="q"', false);
});
