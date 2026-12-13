<?php

/*
 * Droits sur les annonces : publier (RG-02), modifier, retirer, acheter, masquer.
 */

use App\Models\Listing;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('publier demande un compte vendeur Stripe activé (RG-02)', function () {
    expect(User::factory()->seller()->create()->can('create', Listing::class))->toBeTrue()
        ->and(User::factory()->create()->can('create', Listing::class))->toBeFalse();
});

test('ni un compte suspendu, ni un email non vérifié, ni l\'équipe ne publient', function (string $state) {
    $user = User::factory()->seller()->{$state}()->create();

    expect($user->can('create', Listing::class))->toBeFalse();
})->with(['suspended', 'unverified', 'moderator', 'admin']);

test('seul le vendeur modifie son annonce, tant qu\'elle est disponible', function () {
    $listing = Listing::factory()->create();

    expect($listing->seller->can('update', $listing))->toBeTrue()
        ->and(User::factory()->create()->can('update', $listing))->toBeFalse()
        ->and($listing->seller->can('update', Listing::factory()->for($listing->seller, 'seller')->reserved()->create()))->toBeFalse();
});

test('acheter : jamais sa propre annonce, ni une annonce indisponible', function () {
    $listing = Listing::factory()->create();
    $buyer = User::factory()->create();

    expect($buyer->can('buy', $listing))->toBeTrue()
        ->and($listing->seller->can('buy', $listing))->toBeFalse()
        ->and($buyer->can('buy', Listing::factory()->sold()->create()))->toBeFalse();
});

test('un compte suspendu, non vérifié ou de l\'équipe n\'achète pas', function (string $state) {
    $user = User::factory()->{$state}()->create();

    expect($user->can('buy', Listing::factory()->create()))->toBeFalse();
})->with(['suspended', 'unverified', 'moderator', 'admin']);

test('un vendeur suspendu peut encore retirer son annonce, mais plus la modifier', function () {
    $seller = User::factory()->seller()->suspended()->create();
    $listing = Listing::factory()->for($seller, 'seller')->create();

    expect($seller->can('withdraw', $listing))->toBeTrue()
        ->and($seller->can('update', $listing))->toBeFalse();
});

test('remettre en vente : son annonce retirée, avec le droit de publier (RG-02)', function () {
    $listing = Listing::factory()->withdrawn()->create();

    expect($listing->seller->can('republish', $listing))->toBeTrue()
        ->and(User::factory()->seller()->create()->can('republish', $listing))->toBeFalse()
        ->and($listing->seller->can('republish', Listing::factory()->for($listing->seller, 'seller')->create()))->toBeFalse();

    $listing->seller->suspend();

    expect($listing->seller->can('republish', $listing))->toBeFalse();
});

test('une annonce masquée n\'est visible que de son vendeur et de l\'équipe', function () {
    $listing = Listing::factory()->hidden()->create();

    expect(User::factory()->create()->can('view', $listing))->toBeFalse()
        ->and($listing->seller->can('view', $listing))->toBeTrue()
        ->and(User::factory()->moderator()->create()->can('view', $listing))->toBeTrue()
        ->and(Gate::allows('view', $listing))->toBeFalse() // visiteur
        ->and(Gate::allows('view', Listing::factory()->create()))->toBeTrue();
});

test('masquer et réafficher est réservé à l\'équipe', function () {
    $listing = Listing::factory()->create();
    $moderator = User::factory()->moderator()->create();

    expect($moderator->can('hide', $listing))->toBeTrue()
        ->and($moderator->can('unhide', $listing))->toBeFalse()
        ->and(User::factory()->create()->can('hide', $listing))->toBeFalse()
        ->and($moderator->can('unhide', Listing::factory()->hidden()->create()))->toBeTrue()
        ->and($moderator->can('hide', Listing::factory()->sold()->create()))->toBeFalse();
});
