<?php

/*
 * Pages du catalogue (tâche n° 15, US-01) : liste des extensions, page d'une extension, page d'une carte.
 */

use App\Enums\CardRarity;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use Illuminate\Support\Facades\DB;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->set = Set::factory()->create([
        'name' => 'Base Set', 'name_fr' => 'Set de Base', 'slug' => 'base-set', 'released_at' => '1999-01-09',
    ]);
    $this->card = Card::factory()->for($this->set)->create([
        'name' => 'Charizard', 'name_fr' => 'Dracaufeu', 'number' => '4', 'rarity' => CardRarity::RareHolo,
    ]);
});

test('les adresses du catalogue sont lisibles', function () {
    expect($this->set->url())->toEndWith('/extensions/base-set')
        ->and($this->card->url())->toEndWith('/extensions/base-set/dracaufeu-4');
});

test('un visiteur voit la liste des extensions avec leurs compteurs', function () {
    Card::factory()->for($this->set)->create(['number' => '5']);
    Listing::factory()->for($this->card)->count(2)->create();
    // Ni retirée, ni vendue, ni masquée ne compte comme « en vente »
    Listing::factory()->for($this->card)->withdrawn()->create();
    Listing::factory()->for($this->card)->sold()->create();
    Listing::factory()->for($this->card)->hidden()->create();

    $this->get(route('catalog.sets'))
        ->assertOk()
        ->assertSee('Set de Base')
        ->assertSee('Sortie en 1999')
        ->assertSee('2 cartes')
        ->assertSee('2 annonces')
        ->assertSee($this->set->url());
});

test('la page d\'une extension liste ses cartes dans l\'ordre des numéros', function () {
    Card::factory()->for($this->set)->create(['name' => 'Pikachu', 'name_fr' => 'Pikachu', 'number' => '58']);
    Card::factory()->for($this->set)->create(['name' => 'Blastoise', 'name_fr' => 'Tortank', 'number' => '2']);
    // Carte d'une autre extension : absente de la page
    Card::factory()->create(['name' => 'Scyther', 'name_fr' => 'Insécateur']);

    $this->get($this->set->url())
        ->assertOk()
        ->assertSeeInOrder(['Tortank', 'Dracaufeu', 'Pikachu'])
        ->assertDontSee('Insécateur');
});

test('chaque carte affiche son nombre d\'annonces en vente et le prix le plus bas', function () {
    Listing::factory()->for($this->card)->create(['price' => 25_000]);
    Listing::factory()->for($this->card)->create(['price' => 18_000]);
    // Une annonce retirée moins chère ne fausse pas le prix minimum
    Listing::factory()->for($this->card)->withdrawn()->create(['price' => 100]);
    Card::factory()->for($this->set)->create(['name_fr' => 'Pikachu', 'number' => '58']);

    $this->get($this->set->url())
        ->assertOk()
        ->assertSee('2 annonces dès')
        ->assertSee('180,00 €')
        ->assertDontSee('1,00 €')
        ->assertSee('Aucune annonce');
});

test('l\'option « En vente uniquement » masque les cartes sans annonce', function () {
    Listing::factory()->for($this->card)->create();
    Card::factory()->for($this->set)->create(['name' => 'Pikachu', 'name_fr' => 'Pikachu', 'number' => '58']);

    Volt::test('catalog.set', ['set' => $this->set])
        ->assertSee('Pikachu')
        ->set('onlyAvailable', true)
        ->assertSee('Dracaufeu')
        ->assertDontSee('Pikachu');

    // L'option est dans l'adresse : on peut partager la page filtrée
    $this->get($this->set->url().'?en-vente=1')->assertOk()->assertDontSee('Pikachu');
});

test('la page d\'une extension fait le même nombre de requêtes quel que soit le nombre de cartes (pas de N+1)', function () {
    $queriesFor = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($this->set->url())->assertOk();

        return count(DB::getQueryLog());
    };

    Listing::factory()->for($this->card)->create();
    $before = $queriesFor();

    // Numéros fixés : un numéro tiré au hasard pourrait retomber sur le « 4 » de Dracaufeu (unique par extension)
    Card::factory()->for($this->set)->count(10)->sequence(fn ($sequence) => ['number' => (string) (100 + $sequence->index)])->create()
        ->each(fn (Card $card) => Listing::factory()->for($card)->create());

    expect($queriesFor())->toBe($before);
});

test('la page d\'une carte liste ses annonces en vente, de la moins chère à la plus chère', function () {
    $expensive = Listing::factory()->for($this->card)->create(['price' => 30_000]);
    $cheap = Listing::factory()->for($this->card)->create(['price' => 12_000]);
    $withdrawn = Listing::factory()->for($this->card)->withdrawn()->create(['price' => 5_000]);
    $other = Listing::factory()->create(['price' => 1_000]);

    $this->get($this->card->url())
        ->assertOk()
        ->assertSee('Dracaufeu — Set de Base 4')
        ->assertSee('Nom anglais : Charizard')
        ->assertSee('Rare holographique')
        ->assertSee('2 annonces en vente, à partir de')
        ->assertSeeInOrder([$cheap->url(), $expensive->url()])
        ->assertDontSee($withdrawn->url())
        ->assertDontSee($other->url());
});

test('une carte sans annonce l\'indique', function () {
    $this->get($this->card->url())
        ->assertOk()
        ->assertSee('Aucun exemplaire de cette carte n\'est en vente pour le moment.', escape: false);
});

test('un mauvais nom dans l\'adresse de la carte redirige vers l\'adresse canonique (301)', function () {
    $this->get('/extensions/base-set/pikachu-4')
        ->assertMovedPermanently()
        ->assertRedirect($this->card->url());
});

test('une extension ou une carte inconnue donne une 404', function (string $url) {
    $this->get($url)->assertNotFound();
})->with([
    'extension inconnue' => '/extensions/neo-genesis',
    'carte inconnue' => '/extensions/base-set/mew-151',
    'carte d\'une extension inconnue' => '/extensions/neo-genesis/dracaufeu-4',
    'adresse sans numéro' => '/extensions/base-set/dracaufeu',
]);

test('la fiche annonce renvoie vers sa carte et son extension dans le fil d\'Ariane', function () {
    $listing = Listing::factory()->for($this->card)->create();

    $this->get($listing->url())
        ->assertOk()
        ->assertSee(route('catalog.sets'))
        ->assertSee($this->set->url())
        ->assertSee($this->card->url());
});

test('le header mène aux extensions', function () {
    $this->get(route('home'))->assertOk()->assertSee(route('catalog.sets'));
});
