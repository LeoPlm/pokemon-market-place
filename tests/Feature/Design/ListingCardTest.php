<?php

/*
 * Composant carte d'annonce (tâche n° 10) : informations standardisées, toujours échappées.
 */

use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use App\Models\User;

function renderListingCard(Listing $listing, ?string $href = null): string
{
    return (string) test()->blade('<x-listing-card :listing="$listing" :href="$href" />', [
        'listing' => $listing->load(['card.set', 'seller', 'photos']),
        'href' => $href,
    ]);
}

beforeEach(function () {
    $set = Set::factory()->create(['name' => 'Base Set', 'name_fr' => 'Set de Base']);
    $this->card = Card::factory()->for($set)->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu', 'number' => '4']);
});

test('la carte affiche le nom français, l\'extension, l\'état, l\'édition, la langue, le prix et le vendeur', function () {
    $listing = Listing::factory()->for($this->card)->for(User::factory()->seller()->state(['username' => 'Sacha_92']), 'seller')->create([
        'card_condition' => CardCondition::VeryGood,
        'edition' => Edition::FirstEdition,
        'language' => Language::French,
        'price' => 25000,
    ]);

    expect(renderListingCard($listing))
        ->toContain('Dracaufeu — Set de Base 4')
        ->toContain('Très bon état · 1ʳᵉ édition · FR')
        ->toContain('250,00 €')
        ->toContain('Sacha_92');
});

test('une carte gradée affiche l\'organisme et la note à la place de l\'état (RG-07)', function (string $grade, string $expected) {
    $listing = Listing::factory()->for($this->card)->graded()->create([
        'grading_company' => GradingCompany::Psa,
        'grade' => $grade,
    ]);

    expect(renderListingCard($listing))->toContain($expected);
})->with([
    'note entière' => ['9', 'PSA 9 ·'],
    'demi-point' => ['9.5', 'PSA 9,5 ·'],
    'note maximale' => ['10', 'PSA 10 ·'],
]);

test('avec un lien, toute la carte mène à l\'annonce', function () {
    $listing = Listing::factory()->for($this->card)->create();

    expect(renderListingCard($listing, 'https://exemple.test/annonce'))->toContain('href="https://exemple.test/annonce"');
});

test('un pseudo piégé est affiché comme du texte, jamais exécuté (XSS)', function () {
    // 20 caractères au plus (colonne username) : assez pour une balise piégée
    $seller = User::factory()->seller()->create(['username' => '<b onclick=x()>']);
    $listing = Listing::factory()->for($this->card)->for($seller, 'seller')->create();

    expect(renderListingCard($listing))
        ->not->toContain('<b onclick=x()>')
        ->toContain('&lt;b onclick=x()&gt;');
});
