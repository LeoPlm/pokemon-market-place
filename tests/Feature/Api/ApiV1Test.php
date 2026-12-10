<?php

/*
 * API REST v1 (tâche n° 36) : catalogue et annonces publics, jetons Sanctum, commandes de l'utilisateur,
 * autorisations, codes HTTP et limites de débit.
 */

use App\Enums\CardCondition;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Models\Card;
use App\Models\Listing;
use App\Models\Order;
use App\Models\Set;
use App\Models\User;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;

/** Une commande d'une carte vendue par $seller à $buyer. */
function apiOrder(User $seller, User $buyer, string $state = 'paid'): Order
{
    $factory = Order::factory()->for($buyer, 'buyer');
    $order = ($state === 'paid' ? $factory : $factory->{$state}())->create();
    $order->forceFill(['subtotal' => 2_000, 'shipping_fee' => 200, 'protection_fee' => 170, 'total' => 2_370])->save();

    Listing::factory()->for($seller, 'seller')->create(['status' => ListingStatus::Sold, 'order_id' => $order->id, 'price' => 2_000]);

    return $order->fresh();
}

beforeEach(function () {
    Notification::fake();
    RateLimiter::clear('api');
});

describe('catalogue public', function () {
    test('liste les extensions avec leur nombre de cartes', function () {
        $set = Set::factory()->create(['slug' => 'base-set', 'name' => 'Base Set']);
        Card::factory()->for($set)->count(3)->create();

        $this->getJson('/api/v1/sets')
            ->assertOk()
            ->assertJsonPath('data.0.slug', 'base-set')
            ->assertJsonPath('data.0.cards_count', 3);

        $this->getJson('/api/v1/sets/base-set')->assertOk()->assertJsonPath('data.name', 'Base Set');
        $this->getJson('/api/v1/sets/inconnue')->assertNotFound()->assertJsonStructure(['message']);
    });

    test('recherche les cartes par nom français ou anglais, paginées', function () {
        Card::factory()->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu']);
        Card::factory()->create(['name' => 'Pikachu', 'name_fr' => 'Pikachu']);

        $this->getJson('/api/v1/cards?q=dracau')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Charizard')
            ->assertJsonStructure(['data', 'links', 'meta' => ['current_page', 'total', 'per_page']]);

        $this->getJson('/api/v1/cards?q=charizard')->assertJsonCount(1, 'data');
    });

    test('la taille de page est bornée', function () {
        Card::factory()->count(3)->create();

        $this->getJson('/api/v1/cards?per_page=1000')->assertJsonPath('meta.per_page', 50);
        $this->getJson('/api/v1/cards?per_page=-5')->assertJsonPath('meta.per_page', 1);
    });
});

describe('annonces publiques', function () {
    test('seules les annonces disponibles sont listées, avec les filtres de la recherche', function () {
        $card = Card::factory()->create();
        Listing::factory()->for($card)->create(['price' => 1_500, 'card_condition' => CardCondition::LikeNew]);
        Listing::factory()->for($card)->create(['price' => 9_000, 'card_condition' => CardCondition::Damaged]);
        Listing::factory()->for($card)->hidden()->create();
        Listing::factory()->for($card)->reserved()->create();
        Listing::factory()->for($card)->withdrawn()->create();

        $this->getJson('/api/v1/listings')->assertOk()->assertJsonCount(2, 'data');

        $this->getJson('/api/v1/listings?conditions=like_new')
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.price', 1_500)
            ->assertJsonPath('data.0.price_formatted', '15,00 €');

        $this->getJson('/api/v1/listings?max_price=50&sort=price_desc')->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/listings?sort=price_desc')->assertJsonPath('data.0.price', 9_000);
    });

    test('les valeurs hors liste blanche sont ignorées, sans erreur SQL', function () {
        Listing::factory()->count(2)->create();

        $this->getJson("/api/v1/listings?sort=price;DROP TABLE listings&conditions[]=' OR 1=1 --&sets[]=abc")
            ->assertOk()
            ->assertJsonCount(2, 'data');

        expect(Listing::count())->toBe(2);
    });

    test('la fiche d\'une annonce ne donne que le pseudo du vendeur', function () {
        $seller = User::factory()->create(['username' => 'sachaa', 'email' => 'sacha@example.test']);
        $listing = Listing::factory()->for($seller, 'seller')->withPhotos(2)->create();

        $this->getJson("/api/v1/listings/{$listing->id}")
            ->assertOk()
            ->assertJsonPath('data.seller', ['username' => 'sachaa'])
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonMissingPath('data.seller.email')
            ->assertDontSee('sacha@example.test');
    });

    test('une annonce masquée n\'existe pas pour le public, mais reste visible de son vendeur', function () {
        $listing = Listing::factory()->hidden()->create();

        $this->getJson("/api/v1/listings/{$listing->id}")->assertNotFound();

        Sanctum::actingAs($listing->seller);
        $this->getJson("/api/v1/listings/{$listing->id}")->assertOk();
    });
});

describe('jetons d\'accès', function () {
    test('un email et un mot de passe valides donnent un jeton préfixé qui expire', function () {
        $user = User::factory()->create(['email' => 'ash@example.test', 'password' => 'Secret123']);

        $response = $this->postJson('/api/v1/tokens', ['email' => 'ash@example.test', 'password' => 'Secret123', 'device_name' => 'test'])
            ->assertCreated()
            ->assertJsonPath('token_type', 'Bearer')
            ->assertJsonPath('user.username', $user->username);

        expect($response->json('token'))->toContain('|pkm_')
            ->and($response->json('expires_at'))->not->toBeNull();

        // Le jeton en clair n'est pas stocké : seulement son empreinte
        expect(PersonalAccessToken::first()->token)->not->toContain(explode('|', $response->json('token'))[1]);

        $this->withToken($response->json('token'))->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.email', 'ash@example.test');
    });

    test('un mauvais mot de passe est refusé, sans révéler si le compte existe', function () {
        User::factory()->create(['email' => 'ash@example.test', 'password' => 'Secret123']);

        $wrong = $this->postJson('/api/v1/tokens', ['email' => 'ash@example.test', 'password' => 'mauvais', 'device_name' => 'test'])
            ->assertUnprocessable();
        $unknown = $this->postJson('/api/v1/tokens', ['email' => 'personne@example.test', 'password' => 'mauvais', 'device_name' => 'test'])
            ->assertUnprocessable();

        expect($wrong->json('errors'))->toBe($unknown->json('errors'))
            ->and(PersonalAccessToken::count())->toBe(0);
    });

    test('la création de jeton est limitée contre la force brute', function () {
        config(['marketplace.api.login_per_minute' => 3]);

        foreach (range(1, 3) as $attempt) {
            $this->postJson('/api/v1/tokens', ['email' => 'x@example.test', 'password' => 'x', 'device_name' => 't'])->assertUnprocessable();
        }

        $this->postJson('/api/v1/tokens', ['email' => 'x@example.test', 'password' => 'x', 'device_name' => 't'])->assertTooManyRequests();
    });

    test('la révocation du jeton le rend inutilisable', function () {
        $user = User::factory()->create();
        $token = $user->createToken('test')->plainTextToken;

        $this->withToken($token)->deleteJson('/api/v1/tokens/current')->assertNoContent();

        expect($user->tokens()->count())->toBe(0);
    });

    test('l\'espace connecté exige un jeton', function () {
        $this->getJson('/api/v1/me')->assertUnauthorized();
        $this->getJson('/api/v1/orders')->assertUnauthorized();
        $this->withToken('pkm_faux')->getJson('/api/v1/orders')->assertUnauthorized();
    });

    test('les requêtes sont limitées par minute', function () {
        config(['marketplace.api.per_minute' => 2]);

        $this->getJson('/api/v1/sets')->assertOk();
        $this->getJson('/api/v1/sets')->assertOk();
        $this->getJson('/api/v1/sets')->assertTooManyRequests();
    });
});

describe('commandes', function () {
    beforeEach(function () {
        $this->seller = User::factory()->seller()->create(['stripe_account_id' => 'acct_test_seller']);
        $this->buyer = User::factory()->create();
    });

    test('l\'acheteur liste ses achats et le vendeur ses ventes, rien d\'autre', function () {
        $order = apiOrder($this->seller, $this->buyer);
        apiOrder($this->seller, User::factory()->create());

        Sanctum::actingAs($this->buyer);
        $this->getJson('/api/v1/orders')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $order->id)
            ->assertJsonPath('data.0.role', 'buyer')
            ->assertJsonPath('data.0.amounts.total', 2_370);

        Sanctum::actingAs($this->seller);
        $this->getJson('/api/v1/orders?as=seller')->assertJsonCount(2, 'data')->assertJsonPath('data.0.role', 'seller');
        $this->getJson('/api/v1/orders?as=seller&status=shipped')->assertJsonCount(0, 'data');
        $this->getJson('/api/v1/orders')->assertJsonCount(0, 'data');
    });

    test('un tiers ne voit pas la commande des autres (404)', function () {
        $order = apiOrder($this->seller, $this->buyer);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson("/api/v1/orders/{$order->id}")->assertNotFound();

        Sanctum::actingAs($this->buyer);
        $this->getJson("/api/v1/orders/{$order->id}")
            ->assertOk()
            ->assertJsonPath('data.amounts.seller_payout', 2_200)
            ->assertJsonPath('data.status.value', 'paid');
    });

    test('le vendeur expédie la commande avec un numéro de suivi', function () {
        $order = apiOrder($this->seller, $this->buyer);

        Sanctum::actingAs($this->seller);
        $this->postJson("/api/v1/orders/{$order->id}/ship", ['tracking_number' => ''])->assertUnprocessable();
        $this->postJson("/api/v1/orders/{$order->id}/ship", ['tracking_number' => '<script>'])->assertUnprocessable();

        $this->postJson("/api/v1/orders/{$order->id}/ship", ['tracking_number' => 'lt 123456 fr'])
            ->assertOk()
            ->assertJsonPath('data.status.value', 'shipped')
            ->assertJsonPath('data.tracking_number', 'LT 123456 FR');

        expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
    });

    test('l\'acheteur ne peut pas expédier, et une commande expédiée ne se réexpédie pas', function () {
        $order = apiOrder($this->seller, $this->buyer);

        Sanctum::actingAs($this->buyer);
        $this->postJson("/api/v1/orders/{$order->id}/ship", ['tracking_number' => 'LT123456FR'])->assertForbidden();

        $shipped = apiOrder($this->seller, $this->buyer, 'shipped');
        Sanctum::actingAs($this->seller);
        $this->postJson("/api/v1/orders/{$shipped->id}/ship", ['tracking_number' => 'LT123456FR'])->assertForbidden();
    });

    test('l\'acheteur confirme la réception : les fonds sont versés au vendeur', function () {
        $order = apiOrder($this->seller, $this->buyer, 'shipped');

        $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('transferToSeller')->once()->andReturn('tr_test_api'));

        Sanctum::actingAs($this->seller);
        $this->postJson("/api/v1/orders/{$order->id}/confirm-reception")->assertForbidden();

        Sanctum::actingAs($this->buyer);
        $this->postJson("/api/v1/orders/{$order->id}/confirm-reception")
            ->assertOk()
            ->assertJsonPath('data.status.value', 'completed');

        expect($order->fresh()->stripe_transfer_id)->toBe('tr_test_api');
    });

    test('si Stripe ne répond pas, la commande ne change pas (503)', function () {
        $order = apiOrder($this->seller, $this->buyer, 'shipped');

        $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('transferToSeller')
            ->andThrow(new ApiConnectionException('Stripe indisponible')));

        Sanctum::actingAs($this->buyer);
        $this->postJson("/api/v1/orders/{$order->id}/confirm-reception")->assertServiceUnavailable();

        expect($order->fresh()->status)->toBe(OrderStatus::Shipped);
    });
});
