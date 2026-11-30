<?php

/*
 * Commandes, avis (RG-28, RG-29) et litiges (RG-26).
 * Un utilisateur suspendu peut terminer ses commandes en cours.
 */

use App\Models\Dispute;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;

/**
 * Crée une commande dans l'état demandé, avec le vendeur de son annonce.
 *
 * @return array{0: Order, 1: User}
 */
function orderWithSeller(string $state = 'paid'): array
{
    $factory = Order::factory();
    $order = ($state === 'paid' ? $factory : $factory->{$state}())->create();
    $seller = User::factory()->seller()->create();
    Listing::factory()->for($seller, 'seller')->sold($order)->create();

    return [$order, $seller];
}

test('une commande est visible de son acheteur, de son vendeur et de l\'équipe uniquement', function () {
    [$order, $seller] = orderWithSeller();

    expect($order->buyer->can('view', $order))->toBeTrue()
        ->and($seller->can('view', $order))->toBeTrue()
        ->and(User::factory()->moderator()->create()->can('view', $order))->toBeTrue()
        ->and(User::factory()->create()->can('view', $order))->toBeFalse();
});

test('le vendeur expédie une commande payée, l\'acheteur confirme une commande expédiée', function () {
    [$paid, $seller] = orderWithSeller();
    [$shipped] = orderWithSeller('shipped');

    expect($seller->can('ship', $paid))->toBeTrue()
        ->and($paid->buyer->can('ship', $paid))->toBeFalse()
        ->and($paid->buyer->can('confirmReception', $paid))->toBeFalse()
        ->and($shipped->buyer->can('confirmReception', $shipped))->toBeTrue();
});

test('un utilisateur suspendu termine ses commandes en cours', function () {
    [$order, $seller] = orderWithSeller();
    $seller->suspend();
    [$shipped] = orderWithSeller('shipped');
    $shipped->buyer->suspend();

    expect($seller->fresh()->can('ship', $order))->toBeTrue()
        ->and($shipped->buyer->fresh()->can('confirmReception', $shipped))->toBeTrue()
        ->and($shipped->buyer->fresh()->can('create', [Dispute::class, $shipped]))->toBeTrue();
});

test('noter le vendeur : l\'acheteur, une commande terminée, une seule fois (RG-28)', function () {
    [$completed] = orderWithSeller('completed');
    [$shipped] = orderWithSeller('shipped');

    expect($completed->buyer->can('create', [Review::class, $completed]))->toBeTrue()
        ->and($shipped->buyer->can('create', [Review::class, $shipped]))->toBeFalse()
        ->and(User::factory()->create()->can('create', [Review::class, $completed]))->toBeFalse();

    Review::factory()->for($completed)->create();

    expect($completed->buyer->can('create', [Review::class, $completed]))->toBeFalse();
});

test('le vendeur répond une seule fois à un avis (RG-29)', function () {
    [$order, $seller] = orderWithSeller('completed');
    $review = Review::factory()->for($order)->create();

    expect($seller->can('reply', $review))->toBeTrue()
        ->and($order->buyer->can('reply', $review))->toBeFalse();

    $review->forceFill(['seller_reply' => 'Merci !', 'seller_replied_at' => now()])->save();

    expect($seller->can('reply', $review->fresh()))->toBeFalse();
});

test('ouvrir un litige : l\'acheteur, une commande expédiée, une seule fois', function () {
    [$shipped, $seller] = orderWithSeller('shipped');
    [$completed] = orderWithSeller('completed');

    expect($shipped->buyer->can('create', [Dispute::class, $shipped]))->toBeTrue()
        ->and($seller->can('create', [Dispute::class, $shipped]))->toBeFalse()
        ->and($completed->buyer->can('create', [Dispute::class, $completed]))->toBeFalse();

    Dispute::factory()->for($shipped)->create();

    expect($shipped->buyer->can('create', [Dispute::class, $shipped->fresh()]))->toBeFalse();
});

test('trancher un litige ouvert est réservé à l\'équipe non suspendue (RG-26)', function () {
    $dispute = Dispute::factory()->create();

    expect(User::factory()->moderator()->create()->can('resolve', $dispute))->toBeTrue()
        ->and(User::factory()->moderator()->suspended()->create()->can('resolve', $dispute))->toBeFalse()
        ->and($dispute->order->buyer->can('resolve', $dispute))->toBeFalse()
        ->and(User::factory()->moderator()->create()->can('resolve', Dispute::factory()->resolved()->create()))->toBeFalse();
});
