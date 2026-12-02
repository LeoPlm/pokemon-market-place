<?php

/*
 * Machine à états des annonces : les 25 couples (départ, arrivée) sont vérifiés un par un.
 */

use App\Enums\ListingStatus;

dataset('tous les couples de statuts', function () {
    foreach (ListingStatus::cases() as $from) {
        foreach (ListingStatus::cases() as $to) {
            yield "{$from->value} → {$to->value}" => [$from, $to];
        }
    }
});

test('seules les transitions du cycle de vie sont permises', function (ListingStatus $from, ListingStatus $to) {
    // Recopiées à la main depuis AGENT.md : si l'enum est modifié par erreur, le test le voit
    $allowed = [
        'available → reserved', 'available → withdrawn', 'available → hidden',
        'reserved → sold', 'reserved → available', 'reserved → hidden',
        'withdrawn → available',
        'hidden → available',
    ];

    expect($from->canTransitionTo($to))->toBe(in_array("{$from->value} → {$to->value}", $allowed, true));
})->with('tous les couples de statuts');
