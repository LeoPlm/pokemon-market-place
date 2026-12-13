<?php

/*
 * Modifier une annonce (tâche n° 17, RG-10) : tout sauf la carte, tant qu'elle est disponible.
 */

use App\Enums\CardCondition;
use App\Enums\GradingCompany;
use App\Enums\ListingStatus;
use App\Models\Card;
use App\Models\Listing;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Volt\Volt;

beforeEach(function () {
    Storage::fake('public');
    $this->seller = User::factory()->seller()->create();
    $this->listing = Listing::factory()->for($this->seller, 'seller')->withPhotos(2)->create([
        'price' => 1999,
        'card_condition' => CardCondition::VeryGood,
    ]);

    // De vrais fichiers sur le disque, pour vérifier qu'ils sont effacés avec leur photo
    foreach ($this->listing->photos as $photo) {
        Storage::disk('public')->put($photo->path, 'image');
    }
});

// --- Accès ---

test('le vendeur ouvre la modification de son annonce, préremplie', function () {
    $this->actingAs($this->seller)->get(route('listings.edit', $this->listing))->assertOk();

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->assertSet('form.price', '19.99')
        ->assertSet('form.card_condition', CardCondition::VeryGood->value);
});

test('ni l\'annonce d\'un autre, ni une annonce réservée ou vendue ne se modifient (RG-10)', function () {
    $this->actingAs($this->seller);

    $this->get(route('listings.edit', Listing::factory()->create()))->assertForbidden();
    $this->get(route('listings.edit', Listing::factory()->for($this->seller, 'seller')->reserved()->create()))->assertForbidden();
    $this->get(route('listings.edit', Listing::factory()->for($this->seller, 'seller')->sold()->create()))->assertForbidden();
});

// --- Enregistrement ---

test('modifier le prix et passer la carte en gradée', function () {
    $this->actingAs($this->seller);
    $card = $this->listing->card;

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->set('form.price', '25.50')
        ->set('form.is_graded', true)
        ->assertSet('form.card_condition', null) // RG-07 : l'état devenu caché est vidé
        ->set('form.grading_company', GradingCompany::Psa->value)
        ->set('form.grade', '9')
        ->call('save')
        ->assertHasNoErrors()
        ->assertRedirect(route('listings.mine', absolute: false));

    $listing = $this->listing->refresh();

    expect($listing->price)->toBe(2550)
        ->and($listing->is_graded)->toBeTrue()
        ->and($listing->card_condition)->toBeNull()
        ->and($listing->card->is($card))->toBeTrue() // la carte ne change jamais
        ->and($listing->status)->toBe(ListingStatus::Available);
});

test('la carte de référence ne peut pas être changée, même par une requête trafiquée', function () {
    $this->actingAs($this->seller);
    $card = $this->listing->card;

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->set('form.card_id', Card::factory()->create()->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($this->listing->refresh()->card->is($card))->toBeTrue();
});

test('supprimer une photo et en ajouter une : positions renumérotées, ancien fichier effacé', function () {
    $this->actingAs($this->seller);
    [$recto, $verso] = $this->listing->photos->all();

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->call('toggleExistingPhoto', $recto->id)
        ->set('form.photos', [UploadedFile::fake()->image('nouvelle.jpg', 630, 880)])
        ->call('save')
        ->assertHasNoErrors();

    $photos = $this->listing->refresh()->photos;

    expect($photos->pluck('position')->all())->toBe([1, 2])
        ->and($photos->first()->is($verso))->toBeTrue() // l'ancien verso devient la 1re photo
        ->and($photos->last()->path)->toEndWith('.webp')
        ->and(Storage::disk('public')->exists($recto->path))->toBeFalse()
        ->and(Storage::disk('public')->exists($verso->path))->toBeTrue();
});

test('une annonce doit garder au moins 2 photos (RG-08)', function () {
    $this->actingAs($this->seller);

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->call('toggleExistingPhoto', $this->listing->photos->first()->id)
        ->call('save')
        ->assertHasErrors('form.photos');

    expect($this->listing->photos()->count())->toBe(2);
});

test('pas plus de 8 photos en comptant celles gardées (RG-08)', function () {
    $this->actingAs($this->seller);
    $photos = array_map(fn ($i) => UploadedFile::fake()->image("p{$i}.jpg"), range(1, 7));

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->set('form.photos', $photos)
        ->call('save')
        ->assertHasErrors('form.photos');
});

test('une annonce réservée pendant que le vendeur la modifiait n\'est pas enregistrée', function () {
    $this->actingAs($this->seller);
    $component = Volt::test('listings.edit', ['listing' => $this->listing])->set('form.price', '5');

    // Un acheteur passe au paiement entre l'ouverture du formulaire et l'enregistrement (RG-19)
    Listing::whereKey($this->listing->id)->update(['status' => ListingStatus::Reserved->value]);

    $component->call('save')->assertForbidden();

    expect($this->listing->refresh()->price)->toBe(1999);
});

test('la liste des photos à supprimer ne peut pas être envoyée par le navigateur', function () {
    $this->actingAs($this->seller);

    Volt::test('listings.edit', ['listing' => $this->listing])
        ->set('removedPhotoIds', [$this->listing->photos->first()->id]);
})->throws(CannotUpdateLockedPropertyException::class);
