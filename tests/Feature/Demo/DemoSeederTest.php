<?php

/*
 * Données de démo (tâche n° 38) : complètes, cohérentes avec les règles, utilisables sans Internet.
 */

use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Services\OrderPricing;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('public');
    Mail::fake();
    // Hors ligne : les images sont dessinées localement
    Http::fake(fn () => throw new ConnectionException('hors ligne'));
    config(['marketplace.demo.password' => 'demo-de-test', 'marketplace.demo.stripe_account' => null]);
});

test('la démo se charge hors ligne, une seule fois, avec des commandes à tous les stades', function () {
    $this->seed(DatabaseSeeder::class);

    foreach (OrderStatus::cases() as $status) {
        expect(Order::query()->where('status', $status)->exists())->toBeTrue("aucune commande {$status->value}");
    }

    foreach ([ListingStatus::Available, ListingStatus::Sold, ListingStatus::Withdrawn, ListingStatus::Hidden] as $status) {
        expect(Listing::query()->where('status', $status)->exists())->toBeTrue("aucune annonce {$status->value}");
    }

    // RG-08 : au moins un recto et un verso, réellement enregistrés
    Listing::query()->with('photos')->get()->each(function (Listing $listing) {
        expect($listing->photos)->toHaveCount(2);
        Storage::disk('public')->assertExists($listing->photos->first()->path);
    });

    // Montants calculés par le service, vendeur jamais acheteur, dernier statut de l'historique = statut actuel
    Order::query()->with(['listings', 'history'])->get()->each(function (Order $order) {
        expect($order->total)->toBe(app(OrderPricing::class)->quote($order->listings)->total())
            ->and($order->listings->pluck('seller_id'))->not->toContain($order->buyer_id)
            ->and($order->history->sortBy('created_at')->last()->to_status)->toBe($order->status);
    });

    $counts = [User::count(), Listing::count(), Order::count()];
    $this->seed(DatabaseSeeder::class);

    expect([User::count(), Listing::count(), Order::count()])->toBe($counts);
    Mail::assertNothingOutgoing();

    expect(auth()->attempt(['email' => 'sacha_92@example.com', 'password' => 'demo-de-test']))->toBeTrue();
});
