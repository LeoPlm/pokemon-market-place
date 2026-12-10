<?php

/*
 * Traitement des événements Stripe par le job ProcessStripeEvent (tâche n° 22).
 * - checkout.session.completed : le paiement est validé (RG-20) → la commande naît, ses annonces sont vendues.
 * - checkout.session.expired   : la page de paiement a expiré → les annonces redeviennent disponibles (RG-19).
 * - account.updated            : l'état d'un compte vendeur a changé → on le relit chez Stripe (RG-02).
 * Stripe est remplacé par une doublure : aucun test n'appelle le vrai Stripe.
 */

use App\Actions\Checkout\StartCheckout;
use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Enums\ShippingMethod;
use App\Jobs\ProcessStripeEvent;
use App\Models\Checkout;
use App\Models\Listing;
use App\Models\Order;
use App\Models\StripeEvent;
use App\Models\User;
use App\Notifications\CardsSold;
use App\Notifications\OrderConfirmed;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\Notification;
use Mockery\MockInterface;

/** La session Checkout telle que Stripe l'envoie dans data.object. */
function completedSession(Checkout $checkout, string $paymentStatus = 'paid'): array
{
    return [
        'id' => $checkout->stripe_checkout_session_id,
        'object' => 'checkout.session',
        'payment_status' => $paymentStatus,
        'payment_intent' => 'pi_test_123',
        'metadata' => ['checkout_id' => (string) $checkout->id],
    ];
}

beforeEach(function () {
    Notification::fake();

    $this->buyer = User::factory()->create();
    $this->seller = User::factory()->seller()->create();
    $this->listings = Listing::factory()->for($this->seller, 'seller')->count(2)
        ->state(['shipping_method' => ShippingMethod::TrackedLetter])
        ->sequence(['price' => 2_000], ['price' => 3_000])
        ->create();

    // Un vrai passage au paiement (tâche n° 21) : annonces réservées, montants et adresse figés
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('createCheckoutSession')
            ->andReturn(['id' => 'cs_test_123', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_123']);
    });
    $this->checkout = app(StartCheckout::class)->handle($this->buyer, $this->listings->modelKeys(), [
        'first_name' => 'Jean', 'last_name' => 'Dupont', 'address' => '12 rue de la Paix',
        'postal_code' => '75002', 'city' => 'Paris', 'country' => 'FR',
    ]);
});

test('paiement validé : la commande naît avec les montants et l\'adresse figés au clic (RG-16, RG-20)', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));

    $order = Order::sole();
    expect($order)
        ->buyer_id->toBe($this->buyer->id)
        ->status->toBe(OrderStatus::Paid)
        ->subtotal->toBe(5_000)
        ->shipping_fee->toBe(200)
        ->protection_fee->toBe(320)
        ->total->toBe(5_520)
        ->stripe_payment_intent_id->toBe('pi_test_123')
        ->shipping_first_name->toBe('Jean')
        ->shipping_address->toBe('12 rue de la Paix')
        ->shipping_postal_code->toBe('75002')
        ->shipping_city->toBe('Paris')
        ->shipping_country->toBe('FR')
        ->and($order->paid_at)->not->toBeNull();
});

test('paiement validé : les annonces passent « vendue » et rejoignent la commande', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));

    $order = Order::sole();
    $this->listings->each(fn (Listing $listing) => expect($listing->fresh())
        ->status->toBe(ListingStatus::Sold)
        ->order_id->toBe($order->id)
        ->checkout_id->toBeNull());

    expect($this->checkout->fresh())
        ->status->toBe(CheckoutStatus::Paid)
        ->order_id->toBe($order->id);
});

test('paiement validé : l\'acheteur reçoit sa confirmation et le vendeur est prévenu de la vente', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));

    Notification::assertSentTo($this->buyer, OrderConfirmed::class);
    Notification::assertSentTo($this->seller, CardsSold::class);
});

test('les emails détaillent la commande pour l\'acheteur et l\'adresse d\'envoi pour le vendeur', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));
    $order = Order::sole()->load(['listings.card.set', 'listings.seller']);

    $toBuyer = (string) (new OrderConfirmed($order))->toMail($this->buyer)->render();
    $toSeller = (string) (new CardsSold($order))->toMail($this->seller)->render();

    expect($toBuyer)->toContain('Total payé : 55,20 €')
        ->and($toSeller)->toContain('12 rue de la Paix')
        ->and($toSeller)->toContain('52,00 €'); // RG-17 : 50 € de cartes + 2 € de port
});

test('l\'événement est marqué comme traité', function () {
    StripeEvent::record('evt_test_1', 'checkout.session.completed');

    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));

    expect(StripeEvent::find('evt_test_1')->processed_at)->not->toBeNull();
});

test('le même paiement traité deux fois ne crée qu\'une commande (idempotence)', function () {
    // Deux événements différents peuvent annoncer le même paiement : l'action elle-même doit être idempotente
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));
    ProcessStripeEvent::dispatchSync('evt_test_2', 'checkout.session.completed', completedSession($this->checkout));

    expect(Order::count())->toBe(1);
    Notification::assertSentToTimes($this->buyer, OrderConfirmed::class, 1);
});

test('une session terminée mais pas encore payée ne crée pas de commande', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout, 'unpaid'));

    expect(Order::count())->toBe(0)
        ->and($this->listings[0]->fresh()->status)->toBe(ListingStatus::Reserved);
});

test('une session inconnue est ignorée sans erreur', function () {
    $session = ['id' => 'cs_inconnue', 'object' => 'checkout.session', 'payment_status' => 'paid', 'payment_intent' => 'pi_x'];

    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', $session);

    expect(Order::count())->toBe(0);
});

test('un paiement arrivé après la libération des cartes ne crée pas de commande et il est remboursé', function () {
    // Réservation déjà libérée (expirée ou annulée) : les cartes ont pu être achetées par quelqu'un d'autre.
    // L'acheteur est remboursé (tâche n° 23)
    $this->checkout->forceFill(['status' => CheckoutStatus::Expired])->save();
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('refundPayment')->once()->with('pi_test_123', 'refund-late-'.$this->checkout->id, Mockery::any())
            ->andReturn('re_test_1');
    });

    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));

    expect(Order::count())->toBe(0);
});

test('page de paiement expirée : les annonces redeviennent disponibles (RG-19)', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.expired', [
        'id' => 'cs_test_123', 'object' => 'checkout.session', 'status' => 'expired',
    ]);

    $this->listings->each(fn (Listing $listing) => expect($listing->fresh())
        ->status->toBe(ListingStatus::Available)
        ->checkout_id->toBeNull());
    expect($this->checkout->fresh()->status)->toBe(CheckoutStatus::Expired);
});

test('une expiration reçue après le paiement ne touche pas à la commande', function () {
    ProcessStripeEvent::dispatchSync('evt_test_1', 'checkout.session.completed', completedSession($this->checkout));
    ProcessStripeEvent::dispatchSync('evt_test_2', 'checkout.session.expired', ['id' => 'cs_test_123', 'object' => 'checkout.session']);

    expect($this->listings[0]->fresh()->status)->toBe(ListingStatus::Sold);
});

test('account.updated relit chez Stripe l\'état du compte vendeur (RG-02)', function () {
    $seller = User::factory()->create(['stripe_account_id' => 'acct_test_42', 'stripe_account_active' => false]);
    $this->mock(StripeConnect::class)->shouldReceive('isActive')->once()->with('acct_test_42')->andReturnTrue();

    ProcessStripeEvent::dispatchSync('evt_test_1', 'account.updated', ['id' => 'acct_test_42', 'object' => 'account']);

    expect($seller->fresh()->stripe_account_active)->toBeTrue();
});

test('un type d\'événement non géré est ignoré sans erreur', function () {
    StripeEvent::record('evt_test_1', 'customer.created');

    ProcessStripeEvent::dispatchSync('evt_test_1', 'customer.created', ['id' => 'cus_1', 'object' => 'customer']);

    expect(StripeEvent::find('evt_test_1')->processed_at)->not->toBeNull();
});
