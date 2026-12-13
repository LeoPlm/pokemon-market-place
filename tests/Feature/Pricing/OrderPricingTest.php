<?php

/*
 * Calcul des montants d'une commande (RG-14 à RG-17) : le seul service qui calcule de l'argent.
 */

use App\Enums\ShippingMethod;
use App\Models\Listing;
use App\Services\OrderPricing;
use App\Support\Money;

/**
 * Annonce en mémoire (pas besoin de base) : seuls le prix et le mode d'envoi comptent.
 */
function pricedListing(int $price, ShippingMethod $method = ShippingMethod::TrackedLetter): Listing
{
    return Listing::factory()->make(['price' => $price, 'shipping_method' => $method]);
}

test('frais de protection : 0,70 € + 5 % du prix des cartes, arrondis au centime (RG-14)', function (int $subtotal, int $expected) {
    expect(app(OrderPricing::class)->protectionFee($subtotal))->toBe($expected);
})->with([
    'carte à 250 € (maquette)' => [25_000, 1_320],
    'lot à 310 € (maquette)' => [31_000, 1_620],
    'carte à 1 €' => [100, 75],
    'arrondi au centime supérieur : 5 % de 0,10 € = 0,005 €' => [10, 71],
    'arrondi au centime inférieur : 5 % de 0,09 € = 0,0045 €' => [9, 70],
    'prix maximum 10 000 €' => [1_000_000, 50_070],
]);

test('les frais sont paramétrables par la configuration, jamais en dur', function () {
    config(['marketplace.fees.protection_fixed' => 100, 'marketplace.fees.protection_rate' => 300]);
    config(['marketplace.shipping.rates.tracked_letter' => 250]);

    $quote = app(OrderPricing::class)->quote([pricedListing(1_000)]);

    expect($quote->protectionFee)->toBe(130)  // 1 € + 3 % de 10 €
        ->and($quote->shippingFee)->toBe(250);
});

test('le port est payé une fois par commande, au tarif du mode le plus protecteur du lot (RG-15)', function () {
    $quote = app(OrderPricing::class)->quote([
        pricedListing(2_000),
        pricedListing(1_500, ShippingMethod::InsuredParcel),
        pricedListing(1_000),
    ]);

    expect($quote->subtotal)->toBe(4_500)
        ->and($quote->shippingMethod)->toBe(ShippingMethod::InsuredParcel)
        ->and($quote->shippingFee)->toBe(600);
});

test('lettre suivie quand toutes les annonces le permettent (RG-15)', function () {
    $quote = app(OrderPricing::class)->quote([pricedListing(2_000), pricedListing(3_000)]);

    expect($quote->shippingMethod)->toBe(ShippingMethod::TrackedLetter)
        ->and($quote->shippingFee)->toBe(200);
});

test('colis assuré obligatoire au-delà de 100 € de cartes, pas à 100 € pile (RG-15)', function (array $prices, ShippingMethod $expected) {
    $quote = app(OrderPricing::class)->quote(array_map(fn (int $price) => pricedListing($price), $prices));

    expect($quote->shippingMethod)->toBe($expected);
})->with([
    'une carte à 100,00 €' => [[10_000], ShippingMethod::TrackedLetter],
    'une carte à 100,01 €' => [[10_001], ShippingMethod::InsuredParcel],
    'deux cartes à 60 €' => [[6_000, 6_000], ShippingMethod::InsuredParcel],
]);

test('total acheteur et versement au vendeur (RG-16, RG-17) : exemple de la maquette du panier', function () {
    // Commande Sacha_92 : 250 € + 35 € + 25 € = 310 €
    $quote = app(OrderPricing::class)->quote([pricedListing(25_000), pricedListing(3_500), pricedListing(2_500)]);

    expect($quote->subtotal)->toBe(31_000)
        ->and($quote->shippingFee)->toBe(600)
        ->and($quote->protectionFee)->toBe(1_620)
        ->and($quote->total())->toBe(33_220)          // 332,20 € payés par l'acheteur
        ->and($quote->sellerPayout())->toBe(31_600);  // 316,00 € versés au vendeur : prix + port
});

test('une commande vide est refusée', function () {
    app(OrderPricing::class)->quote([]);
})->throws(InvalidArgumentException::class);

test('affichage des montants en euros', function (int $cents, string $expected) {
    expect(Money::format($cents))->toBe($expected);
})->with([
    [33_220, '332,20 €'],
    [75, '0,75 €'],
    [1_000_000, '10 000,00 €'],
]);
