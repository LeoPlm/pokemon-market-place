<?php

/*
 * Profil public (n° 14), suppression de compte (RG-03) et tableau de bord (n° 24).
 */

use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use Livewire\Volt\Volt;

function accountOrder(User $buyer, User $seller, string $state): Order
{
    $factory = Order::factory()->for($buyer, 'buyer');
    $order = ($state === 'paid' ? $factory : $factory->{$state}())->create();
    Listing::factory()->for($seller, 'seller')->create(['order_id' => $order->id, 'status' => ListingStatus::Sold]);

    return $order;
}

test('le profil public montre les annonces en vente et les avis, jamais les données personnelles', function () {
    $seller = User::factory()->seller()->create(['username' => 'ondine_75', 'email' => 'ondine@example.test', 'last_name' => 'Nomsecret', 'address' => '12 rue Cachée']);
    $available = Listing::factory()->for($seller, 'seller')->create();
    $withdrawn = Listing::factory()->for($seller, 'seller')->create(['status' => ListingStatus::Withdrawn]);
    $order = accountOrder(User::factory()->create(), $seller, 'completed');
    Review::factory()->for($order)->create(['rating' => 4, 'comment' => 'Envoi soigné']);

    $this->get(route('users.show', $seller))
        ->assertOk()
        ->assertSee('ondine_75')->assertSee($available->url(), false)->assertSee('Envoi soigné')->assertSee('1 vente')
        ->assertDontSee($withdrawn->url(), false)
        ->assertDontSee('ondine@example.test')->assertDontSee('Nomsecret')->assertDontSee('rue Cachée');
});

test('supprimer son compte l\'anonymise et garde l\'historique des commandes', function () {
    $user = User::factory()->seller()->create(['first_name' => 'Ondine', 'email' => 'ondine@example.test', 'address' => '12 rue X']);
    $listing = Listing::factory()->for($user, 'seller')->create();
    $order = accountOrder($user, User::factory()->seller()->create(), 'completed');
    $user->createToken('appli');

    $this->actingAs($user);
    Volt::test('settings.delete-user-form')->set('password', 'password')->call('deleteUser')->assertHasNoErrors();

    $user->refresh();
    expect($user->isAnonymized())->toBeTrue()
        ->and($user->first_name)->toBeNull()
        ->and($user->address)->toBeNull()
        ->and($user->email)->not->toContain('ondine')
        ->and($user->tokens()->count())->toBe(0)
        ->and($listing->fresh()->status)->toBe(ListingStatus::Withdrawn)
        ->and($order->fresh()->buyer_id)->toBe($user->id);

    $this->get(route('users.show', $user))->assertNotFound();
});

test('un compte avec une commande en cours ne peut pas être supprimé', function (string $role) {
    $user = User::factory()->seller()->create();
    $other = User::factory()->seller()->create();
    $role === 'acheteur' ? accountOrder($user, $other, 'shipped') : accountOrder($other, $user, 'paid');

    $this->actingAs($user);
    Volt::test('settings.delete-user-form')->set('password', 'password')->call('deleteUser')->assertHasErrors('password');

    expect($user->fresh()->isAnonymized())->toBeFalse();
})->with(['acheteur', 'vendeur']);

test('le tableau de bord liste ce qui est à faire, côté achat et côté vente', function () {
    $user = User::factory()->seller()->create();
    $other = User::factory()->seller()->create();
    $toShip = accountOrder($other, $user, 'paid');
    $toConfirm = accountOrder($user, $other, 'shipped');
    $toReview = accountOrder($user, $other, 'completed');

    $this->actingAs($user)->get(route('dashboard'))
        ->assertOk()
        ->assertSee("Expédier la commande n° {$toShip->id}")
        ->assertSee("Confirmer la réception de la commande n° {$toConfirm->id}")
        ->assertSee("Noter le vendeur de la commande n° {$toReview->id}");

    expect($toShip->status)->toBe(OrderStatus::Paid);
});

test('le tableau de bord ne montre pas les commandes des autres', function () {
    $order = accountOrder(User::factory()->create(), User::factory()->seller()->create(), 'paid');

    $this->actingAs(User::factory()->create())->get(route('dashboard'))
        ->assertOk()->assertSee('Rien à')->assertDontSee("n° {$order->id}");
});
