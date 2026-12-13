<?php

use App\Enums\ListingStatus;
use App\Exceptions\InvalidListingTransition;
use App\Models\Listing;

test('une transition permise est enregistrée en base', function () {
    $listing = Listing::factory()->create();

    $listing->transitionTo(ListingStatus::Withdrawn);

    expect($listing->status)->toBe(ListingStatus::Withdrawn)
        ->and($listing->fresh()->status)->toBe(ListingStatus::Withdrawn);
});

test('une transition interdite lève une exception et ne change rien', function () {
    $listing = Listing::factory()->sold()->create();

    expect(fn () => $listing->transitionTo(ListingStatus::Available))->toThrow(InvalidListingTransition::class)
        ->and($listing->fresh()->status)->toBe(ListingStatus::Sold);
});

test('un changement fait entre-temps en base n\'est jamais écrasé', function () {
    $listing = Listing::factory()->create(); // chargée « disponible »

    // Pendant ce temps, un acheteur la réserve (autre requête)
    Listing::whereKey($listing->id)->update(['status' => ListingStatus::Reserved->value]);

    expect(fn () => $listing->transitionTo(ListingStatus::Withdrawn))->toThrow(InvalidListingTransition::class)
        ->and($listing->fresh()->status)->toBe(ListingStatus::Reserved);
});
