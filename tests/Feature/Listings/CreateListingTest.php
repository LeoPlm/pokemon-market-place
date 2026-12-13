<?php

/*
 * Créer une annonce (tâche n° 16) : accès (RG-01, RG-02), validation (RG-04 à RG-09),
 * enregistrement (prix en centimes, publication immédiate RG-11, photos réencodées).
 */

use App\Actions\Listings\CreateListing;
use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ListingStatus;
use App\Enums\ShippingMethod;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Set;
use App\Models\User;
use App\Services\ListingPhotoStorage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('public');
    $this->seller = User::factory()->seller()->create();
    $this->card = Card::factory()->create(['name' => 'Charizard']);
});

/**
 * Le formulaire rempli avec des données valides (carte non gradée).
 * Les photos se passent en paramètre : Livewire AJOUTE les fichiers envoyés à ceux déjà présents,
 * un second set('form.photos') ne remplacerait donc pas les deux photos par défaut.
 *
 * @param  array<int, UploadedFile>|null  $photos
 */
function validListingForm(Card $card, ?array $photos = null): Testable
{
    return Volt::test('listings.create')
        ->set('form.card_id', $card->id)
        ->set('form.card_condition', CardCondition::VeryGood->value)
        ->set('form.edition', Edition::Unlimited->value)
        ->set('form.language', Language::French->value)
        ->set('form.photos', $photos ?? [
            UploadedFile::fake()->image('recto.jpg', 630, 880),
            UploadedFile::fake()->image('verso.png', 630, 880),
        ])
        ->set('form.price', '19.99')
        ->set('form.shipping_method', ShippingMethod::TrackedLetter->value);
}

// --- Accès ---

test('un vendeur actif accède au formulaire', function () {
    $this->actingAs($this->seller)->get(route('listings.create'))->assertOk();
});

test('sans compte vendeur Stripe activé, la page est interdite (RG-02)', function () {
    $this->actingAs(User::factory()->create())->get(route('listings.create'))->assertForbidden();
});

test('un email non vérifié est renvoyé vers la vérification (RG-01)', function () {
    $this->actingAs(User::factory()->seller()->unverified()->create())
        ->get(route('listings.create'))
        ->assertRedirect(route('verification.notice'));
});

test('un visiteur est renvoyé vers la connexion', function () {
    $this->get(route('listings.create'))->assertRedirect(route('login'));
});

test('un vendeur suspendu ne peut pas publier', function () {
    $this->actingAs(User::factory()->seller()->suspended()->create());

    Volt::test('listings.create')->assertForbidden();
});

// --- Enregistrement ---

test('publier une annonce valide', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card)
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('listings.mine', absolute: false));

    $listing = Listing::sole();

    expect($listing->seller->is($this->seller))->toBeTrue()
        ->and($listing->card->is($this->card))->toBeTrue()
        ->and($listing->price)->toBe(1999) // RG-09 : 19,99 € stockés en centimes
        ->and($listing->status)->toBe(ListingStatus::Available) // RG-11 : visible immédiatement
        ->and($listing->photos->pluck('position')->all())->toBe([1, 2]);
});

test('les photos sont réencodées en WebP avec une miniature', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card)->call('save')->assertHasNoErrors();

    foreach (Listing::sole()->photos as $photo) {
        expect($photo->path)->toEndWith('.webp')
            ->and($photo->path)->not->toContain('recto') // nom de fichier généré, jamais celui d'origine
            ->and(Storage::disk('public')->exists($photo->path))->toBeTrue()
            ->and(Storage::disk('public')->exists(ListingPhotoStorage::thumbnailPath($photo->path)))->toBeTrue();
    }
});

test('une carte gradée remplace l\'état par l\'organisme et la note (RG-07)', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card)
        ->set('form.is_graded', true)
        ->set('form.card_condition', null)
        ->set('form.grading_company', GradingCompany::Psa->value)
        ->set('form.grade', '9.5')
        ->call('save')
        ->assertHasNoErrors();

    $listing = Listing::sole();

    expect($listing->is_graded)->toBeTrue()
        ->and($listing->card_condition)->toBeNull()
        ->and($listing->grade)->toBe('9.5');
});

test('le vendeur, le statut et la commande ne viennent jamais du formulaire', function () {
    $this->actingAs($this->seller);
    $other = User::factory()->seller()->create();

    // Même si un champ trafiqué arrivait jusqu'à l'action, il serait ignoré (hors $fillable)
    app(CreateListing::class)->handle($this->seller, [
        'card_id' => $this->card->id, 'is_graded' => false, 'card_condition' => 'very_good',
        'grading_company' => null, 'grade' => null, 'edition' => 'unlimited', 'language' => 'fr',
        'shipping_method' => 'tracked_letter', 'description' => null, 'price' => '10',
        'seller_id' => $other->id, 'status' => 'sold', 'order_id' => 999,
    ], [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')]);

    $listing = Listing::sole();

    expect($listing->seller->is($this->seller))->toBeTrue()
        ->and($listing->status)->toBe(ListingStatus::Available)
        ->and($listing->order_id)->toBeNull();
});

// --- Validation ---

test('les champs invalides sont refusés', function (string $field, mixed $value, string $errorKey) {
    $this->actingAs($this->seller);

    validListingForm($this->card)
        ->set($field, $value)
        ->call('save')
        ->assertHasErrors($errorKey);

    expect(Listing::count())->toBe(0);
})->with([
    'prix sous 1 € (RG-09)' => ['form.price', '0.50', 'form.price'],
    'prix au-dessus de 10 000 € (RG-09)' => ['form.price', '10000.01', 'form.price'],
    'prix à 3 décimales' => ['form.price', '12.345', 'form.price'],
    'carte inexistante (RG-04)' => ['form.card_id', 999999, 'form.card_id'],
    'état hors liste (RG-05)' => ['form.card_condition', 'parfait', 'form.card_condition'],
    'langue hors liste (RG-06)' => ['form.language', 'klingon', 'form.language'],
]);

test('une seule photo est refusée (RG-08 : recto et verso)', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card, [UploadedFile::fake()->image('recto.jpg')])
        ->call('save')
        ->assertHasErrors('form.photos');
});

test('plus de 8 photos sont refusées (RG-08)', function () {
    $this->actingAs($this->seller);

    $photos = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 9));

    validListingForm($this->card, $photos)->call('save')->assertHasErrors('form.photos');
});

test('un fichier qui n\'est pas une image est refusé', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card, [
        UploadedFile::fake()->image('recto.jpg'),
        UploadedFile::fake()->create('verso.pdf', 100, 'application/pdf'),
    ])
        ->call('save')
        ->assertHasErrors('form.photos.1');
});

test('une photo de plus de 5 Mo est refusée (RG-08)', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card, [
        UploadedFile::fake()->image('recto.jpg'),
        UploadedFile::fake()->image('verso.jpg')->size(6000),
    ])
        ->call('save')
        ->assertHasErrors('form.photos.1');
});

test('une carte gradée sans note, ou avec une note hors demi-points, est refusée (RG-07)', function (?string $grade) {
    $this->actingAs($this->seller);

    validListingForm($this->card)
        ->set('form.is_graded', true)
        ->set('form.card_condition', null)
        ->set('form.grading_company', GradingCompany::Psa->value)
        ->set('form.grade', $grade)
        ->call('save')
        ->assertHasErrors('form.grade');
})->with([null, '8.3', '11']);

test('une carte gradée ne peut pas avoir d\'état en plus, même par une requête trafiquée (RG-07)', function () {
    $this->actingAs($this->seller);

    // L'écran vide l'état en cochant « gradée » ; on le renvoie ensuite, comme le ferait une requête forgée
    validListingForm($this->card)
        ->set('form.is_graded', true)
        ->set('form.card_condition', CardCondition::VeryGood->value)
        ->set('form.grading_company', GradingCompany::Psa->value)
        ->set('form.grade', '9')
        ->call('save')
        ->assertHasErrors('form.card_condition');
});

test('cocher « gradée » vide l\'état devenu caché, et inversement (RG-07)', function () {
    $this->actingAs($this->seller);

    validListingForm($this->card)
        ->set('form.is_graded', true)
        ->assertSet('form.card_condition', null)
        ->set('form.grading_company', GradingCompany::Psa->value)
        ->set('form.grade', '9')
        ->call('save')
        ->assertHasNoErrors();

    expect(Listing::sole()->card_condition)->toBeNull();
});

test('le message d\'erreur d\'un champ disparaît quand on le corrige', function () {
    $this->actingAs($this->seller);

    Volt::test('listings.create')
        ->set('step', 2)
        ->call('next')
        ->assertHasErrors('form.edition')
        ->set('form.edition', Edition::Unlimited->value)
        ->assertHasNoErrors('form.edition');
});

// --- Étapes et autocomplétion ---

test('on ne passe pas à l\'étape suivante sans avoir choisi de carte', function () {
    $this->actingAs($this->seller);

    Volt::test('listings.create')
        ->call('next')
        ->assertHasErrors('form.card_id')
        ->assertSet('step', 1)
        ->call('selectCard', $this->card->id)
        ->call('next')
        ->assertHasNoErrors()
        ->assertSet('step', 2);
});

test('l\'autocomplétion trouve une carte par son nom et son extension', function () {
    $this->actingAs($this->seller);
    $jungle = Set::factory()->create(['name' => 'Jungle', 'slug' => 'jungle']);
    Card::factory()->for($jungle)->create(['name' => 'Pikachu']);

    $component = Volt::test('listings.create');

    expect($component->set('cardSearch', 'chari')->get('cards')->pluck('name')->all())->toBe(['Charizard'])
        ->and($component->set('cardSearch', 'pikachu jungle')->get('cards'))->toHaveCount(1)
        ->and($component->set('cardSearch', 'pikachu base')->get('cards'))->toHaveCount(0)
        ->and($component->set('cardSearch', '%%')->get('cards'))->toHaveCount(0); // jokers SQL échappés
});

test('l\'autocomplétion trouve une carte en français, nom et extension', function () {
    $this->actingAs($this->seller);
    $baseSet = Set::factory()->create(['name' => 'Base Set', 'name_fr' => 'Set de Base', 'slug' => 'base-set']);
    $dracaufeu = Card::factory()->for($baseSet)->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu']);

    $component = Volt::test('listings.create');

    expect($component->set('cardSearch', 'dracau')->get('cards')->pluck('id')->all())->toBe([$dracaufeu->id])
        ->and($component->set('cardSearch', 'dracaufeu set de base')->get('cards'))->toHaveCount(1)
        ->and($component->set('cardSearch', 'charizard base')->get('cards')->pluck('id'))->toContain($dracaufeu->id);
});
