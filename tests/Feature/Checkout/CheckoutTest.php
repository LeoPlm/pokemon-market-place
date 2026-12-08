<?php

/*
 * Passage au paiement (tâche n° 21) : réservation 30 min sous verrou (RG-19), montants figés (RG-16),
 * page Stripe Checkout, annulation et libération des réservations expirées.
 * Stripe est remplacé par une doublure : aucun test n'appelle le vrai Stripe.
 */

use App\Actions\Checkout\StartCheckout;
use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Enums\ShippingMethod;
use App\Models\Checkout;
use App\Models\Listing;
use App\Models\User;
use App\Services\Cart;
use App\Services\StripeConnect;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;

/** Adresse de livraison valide, telle que la transmet le panier. */
function checkoutAddress(): array
{
    return [
        'first_name' => 'Jean', 'last_name' => 'Dupont', 'address' => '12 rue de la Paix',
        'postal_code' => '75002', 'city' => 'Paris', 'country' => 'FR',
    ];
}

/** Doublure de Stripe : la page de paiement est créée sans appel réseau. */
function fakeStripeCheckout(MockInterface $stripe): void
{
    $stripe->shouldReceive('createCheckoutSession')
        ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123']);
}

beforeEach(function () {
    $this->buyer = User::factory()->create([
        'first_name' => 'Jean', 'last_name' => 'Dupont', 'address' => '12 rue de la Paix',
        'postal_code' => '75002', 'city' => 'Paris', 'country' => 'FR',
    ]);
    $this->seller = User::factory()->seller()->create();
    // Mode d'envoi fixé : la factory le tire au hasard, et un colis assuré changerait les frais de port attendus
    $this->listings = Listing::factory()->for($this->seller, 'seller')->count(2)
        ->state(['shipping_method' => ShippingMethod::TrackedLetter])
        ->sequence(['price' => 2_000], ['price' => 3_000])
        ->create();
});

test('payer réserve les cartes, fige les montants et l\'adresse, puis envoie vers Stripe', function () {
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('createCheckoutSession')->once()
            ->withArgs(function (Checkout $checkout, CarbonInterface $expiresAt) {
                // La page Stripe vit au moins 30 minutes (RG-19, minimum imposé par Stripe)
                return $checkout->listings->count() === 2 && $expiresAt->gte(now()->addMinutes(30));
            })
            ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123']);
    });

    $cart = app(Cart::class);
    $this->listings->each(fn (Listing $listing) => $cart->add($listing));
    $this->actingAs($this->buyer);

    Volt::test('cart.show')->call('pay')->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_123');

    $checkout = Checkout::sole();
    expect($checkout)
        ->buyer_id->toBe($this->buyer->id)
        ->status->toBe(CheckoutStatus::Pending)
        ->stripe_checkout_session_id->toBe('cs_test_123')
        ->subtotal->toBe(5_000)
        ->shipping_fee->toBe(200)
        ->protection_fee->toBe(320)
        ->total->toBe(5_520)
        ->shipping_city->toBe('Paris')
        ->shipping_country->toBe('FR');

    // RG-19 : réservées, rattachées à ce paiement ; et toujours dans le panier tant que rien n'est payé
    $this->listings->each(fn (Listing $listing) => expect($listing->fresh())
        ->status->toBe(ListingStatus::Reserved)
        ->checkout_id->toBe($checkout->id));
    expect($cart->count())->toBe(2);
});

test('les montants sont relus en base au paiement, jamais repris de l\'affichage', function () {
    $this->mock(StripeConnect::class, fakeStripeCheckout(...));
    app(Cart::class)->add($this->listings[0]);
    $this->actingAs($this->buyer);

    $page = Volt::test('cart.show');

    // Le vendeur change son prix pendant que l'acheteur regarde son panier
    $this->listings[0]->forceFill(['price' => 2_500])->save();

    $page->call('pay');

    expect(Checkout::sole())->subtotal->toBe(2_500);
});

test('l\'adresse de livraison est obligatoire et validée côté serveur', function () {
    $this->mock(StripeConnect::class)->shouldNotReceive('createCheckoutSession');
    app(Cart::class)->add($this->listings[0]);
    $this->actingAs($this->buyer);

    Volt::test('cart.show')
        ->set('address', '')
        ->set('postalCode', '<script>')
        ->set('country', 'US')
        ->call('pay')
        ->assertHasErrors(['address' => 'required', 'postalCode' => 'regex', 'country' => 'in']);

    expect(Checkout::count())->toBe(0);
});

test('impossible d\'acheter sa propre annonce (RG-18)', function () {
    $this->mock(StripeConnect::class)->shouldNotReceive('createCheckoutSession');

    expect(fn () => app(StartCheckout::class)->handle($this->seller, [$this->listings[0]->id], checkoutAddress()))
        ->toThrow(ValidationException::class, 'Vous ne pouvez pas acheter votre propre annonce.');

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Available);
});

test('une carte déjà réservée par un autre acheteur est refusée : pas de double vente', function () {
    $this->mock(StripeConnect::class, fakeStripeCheckout(...));
    $first = User::factory()->create();

    app(StartCheckout::class)->handle($first, [$this->listings[0]->id], checkoutAddress());

    expect(fn () => app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id], checkoutAddress()))
        ->toThrow(ValidationException::class, 'est en cours d\'achat par un autre membre');

    expect(Checkout::count())->toBe(1);
});

test('une carte vendue ou retirée est refusée', function (string $state) {
    $this->mock(StripeConnect::class)->shouldNotReceive('createCheckoutSession');
    $listing = Listing::factory()->for($this->seller, 'seller')->{$state}()->create();

    expect(fn () => app(StartCheckout::class)->handle($this->buyer, [$listing->id], checkoutAddress()))
        ->toThrow(ValidationException::class, 'n\'est plus disponible');
})->with(['sold', 'withdrawn']);

test('une commande ne regroupe que les cartes d\'un même vendeur (RG-18)', function () {
    $this->mock(StripeConnect::class)->shouldNotReceive('createCheckoutSession');
    $otherSeller = Listing::factory()->create();

    expect(fn () => app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id, $otherSeller->id], checkoutAddress()))
        ->toThrow(ValidationException::class, 'même vendeur');

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Available);
});

test('un compte suspendu ou non vérifié ne peut pas payer', function (string $state) {
    $this->mock(StripeConnect::class)->shouldNotReceive('createCheckoutSession');
    $buyer = User::factory()->{$state}()->create();

    expect(fn () => app(StartCheckout::class)->handle($buyer, [$this->listings[0]->id], checkoutAddress()))
        ->toThrow(ValidationException::class);
})->with(['suspended', 'unverified']);

test('si Stripe est indisponible, les cartes redeviennent disponibles tout de suite', function () {
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('createCheckoutSession')->andThrow(new ApiConnectionException('Stripe injoignable'));
    });
    app(Cart::class)->add($this->listings[0]);
    $this->actingAs($this->buyer);

    Volt::test('cart.show')->call('pay')->assertHasErrors('cart')->assertNoRedirect();

    expect($this->listings[0]->fresh())->status->toBe(ListingStatus::Available)->checkout_id->toBeNull()
        ->and(Checkout::sole()->status)->toBe(CheckoutStatus::Expired);
});

test('les réservations expirées sont libérées par la tâche planifiée, après la marge (RG-19)', function () {
    $this->mock(StripeConnect::class, fakeStripeCheckout(...));
    $checkout = app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id], checkoutAddress());

    // Pas encore expirée : rien ne bouge
    $this->artisan('checkouts:release-expired')->assertSuccessful();
    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Reserved);

    // Expirée depuis moins que la marge (5 min) : on laisse au webhook le temps d'arriver
    $this->travelTo($checkout->expires_at->copy()->addMinutes(2));
    $this->artisan('checkouts:release-expired');
    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Reserved);

    $this->travelTo($checkout->expires_at->copy()->addMinutes(6));
    $this->artisan('checkouts:release-expired')->expectsOutputToContain('1 réservation(s) libérée(s)');

    expect($this->listings[0]->fresh())->status->toBe(ListingStatus::Available)->checkout_id->toBeNull()
        ->and($checkout->fresh()->status)->toBe(CheckoutStatus::Expired);
});

test('un paiement validé n\'est jamais libéré par la tâche planifiée', function () {
    $checkout = Checkout::factory()->for($this->buyer, 'buyer')->paid()->expiredReservation()->create();
    $this->listings[0]->forceFill(['status' => ListingStatus::Reserved, 'checkout_id' => $checkout->id])->save();

    $this->artisan('checkouts:release-expired');

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Reserved);
});

test('le planificateur lance la libération des réservations chaque minute', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('checkouts:release-expired');
});

test('annuler depuis Stripe ferme la page de paiement et libère les cartes', function () {
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        fakeStripeCheckout($stripe);
        $stripe->shouldReceive('expireCheckoutSession')->once()->with('cs_test_123')->andReturnTrue();
    });
    $checkout = app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id], checkoutAddress());

    $this->actingAs($this->buyer)
        ->get(route('checkout.cancel', $checkout))
        ->assertRedirect(route('cart'));

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Available)
        ->and($checkout->fresh()->status)->toBe(CheckoutStatus::Expired);
});

test('annuler un paiement qui a déjà abouti chez Stripe ne libère rien', function () {
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        fakeStripeCheckout($stripe);
        $stripe->shouldReceive('expireCheckoutSession')->andReturnFalse(); // statut « complete » chez Stripe
    });
    $checkout = app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id], checkoutAddress());

    $this->actingAs($this->buyer)
        ->get(route('checkout.cancel', $checkout))
        ->assertRedirect(route('checkout.success', $checkout));

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Reserved);
});

test('personne d\'autre que l\'acheteur ne peut voir ni annuler son paiement', function () {
    $this->mock(StripeConnect::class)->shouldNotReceive('expireCheckoutSession');
    $checkout = Checkout::factory()->for($this->buyer, 'buyer')->create();
    $this->actingAs(User::factory()->create());

    $this->get(route('checkout.success', $checkout))->assertForbidden();
    $this->get(route('checkout.cancel', $checkout))->assertForbidden();
});

test('le retour de Stripe ne valide pas le paiement : seul le webhook le fera (RG-20)', function () {
    $checkout = Checkout::factory()->for($this->buyer, 'buyer')->create();

    $this->actingAs($this->buyer)
        ->get(route('checkout.success', $checkout))
        ->assertOk()
        ->assertSee('Paiement en cours de validation');

    expect($checkout->fresh()->status)->toBe(CheckoutStatus::Pending);
});

test('la page de suivi indique un paiement validé ou non abouti', function () {
    $paid = Checkout::factory()->for($this->buyer, 'buyer')->paid()->create();
    $expired = Checkout::factory()->for($this->buyer, 'buyer')->create(['status' => CheckoutStatus::Expired]);
    $this->actingAs($this->buyer);

    $this->get(route('checkout.success', $paid))->assertSee('Commande confirmée');
    $this->get(route('checkout.success', $expired))->assertSee('Paiement non abouti');
});

test('une annonce réservée ne peut plus être modifiée par son vendeur (RG-10)', function () {
    $this->mock(StripeConnect::class, fakeStripeCheckout(...));
    app(StartCheckout::class)->handle($this->buyer, [$this->listings[0]->id], checkoutAddress());

    expect($this->seller->can('update', $this->listings[0]->fresh()))->toBeFalse();
});
