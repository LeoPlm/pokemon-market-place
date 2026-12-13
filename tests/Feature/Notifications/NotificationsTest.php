<?php

/*
 * Notifications du site (tâche n° 34) : envoyées par email et affichées dans l'espace connecté.
 */

use App\Enums\ListingStatus;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Notifications\CardsSold;
use App\Notifications\OrderConfirmed;
use App\Notifications\OrderShipped;
use Livewire\Volt\Volt;

beforeEach(function () {
    $this->seller = User::factory()->seller()->create();
    $this->order = Order::factory()->shipped()->create();
    Listing::factory()->for($this->seller, 'seller')->create(['order_id' => $this->order->id, 'status' => ListingStatus::Sold]);
});

test('une notification est enregistrée pour le site et ouvre la bonne page', function (string $class) {
    $this->seller->notify(new $class($this->order));
    $notification = $this->seller->notifications()->firstOrFail();

    $this->actingAs($this->seller);
    Volt::test('notifications.index')
        ->assertSee($notification->data['title'])
        ->call('open', $notification->id)
        ->assertRedirect(route('orders.show', $this->order));

    expect($notification->fresh()->read_at)->not->toBeNull();
})->with([CardsSold::class, OrderConfirmed::class, OrderShipped::class]);

test('personne ne peut ouvrir la notification d\'un autre', function () {
    $this->seller->notify(new CardsSold($this->order));
    $id = $this->seller->notifications()->firstOrFail()->id;

    $this->actingAs(User::factory()->create());
    Volt::test('notifications.index')->call('open', $id)->assertNotFound();

    expect($this->seller->notifications()->firstOrFail()->read_at)->toBeNull();
});

test('la cloche compte les non lues et tout marquer comme lu la vide', function () {
    $this->seller->notify(new CardsSold($this->order));
    $this->actingAs($this->seller);

    Volt::test('notifications.badge')->assertSee('1 non lues');
    Volt::test('notifications.index')->call('markAllAsRead');
    Volt::test('notifications.badge')->assertSee('0 non lues');
});

test('les emails portent le nom du site et sa couleur', function () {
    $html = (string) (new CardsSold($this->order))->toMail($this->seller)->render();

    expect($html)->toContain(config('app.name'))->toContain('#0f766e');
});
