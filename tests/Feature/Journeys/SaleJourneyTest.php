<?php

/*
 * Tests critiques (tâche n° 37) : le parcours complet d'une vente, le MVP (AGENT.md §10), de bout en bout.
 * Chaque étape est testée en détail dans son propre fichier ; ici on vérifie qu'elles s'enchaînent, avec les
 * vrais composants et les vraies actions. Seul Stripe est remplacé par une doublure.
 *
 *   publier → réserver et payer → webhook → expédier → confirmer → fonds versés au vendeur
 *                                                    ↘ litige → remboursement de l'acheteur
 */

use App\Actions\Checkout\StartCheckout;
use App\Enums\CardCondition;
use App\Enums\CheckoutStatus;
use App\Enums\Edition;
use App\Enums\Language;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Enums\ShippingMethod;
use App\Jobs\ProcessStripeEvent;
use App\Models\Card;
use App\Models\Checkout;
use App\Models\Dispute;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Services\StripeConnect;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();
    Storage::fake('public');
    Storage::fake('local');

    $this->seller = User::factory()->seller()->create(['stripe_account_id' => 'acct_journey']);
    $this->buyer = User::factory()->create();
    $this->moderator = User::factory()->moderator()->create();
    $this->card = Card::factory()->create(['name' => 'Charizard', 'name_fr' => 'Dracaufeu']);

    // Doublure de Stripe, avec les appels attendus sur tout le parcours
    $this->stripe = $this->mock(StripeConnect::class);
    $this->stripe->shouldReceive('createCheckoutSession')->andReturn(['id' => 'cs_journey', 'url' => 'https://checkout.stripe.com/c/pay/cs_journey']);
});

/** Étapes communes : le vendeur publie, l'acheteur paie, Stripe confirme. Renvoie la commande née du webhook. */
function journeyUntilPaid(object $test): Order
{
    // 1. Le vendeur publie une annonce à 120 € : visible tout de suite (RG-11)
    Volt::actingAs($test->seller)->test('listings.create')
        ->set('form.card_id', $test->card->id)
        ->set('form.card_condition', CardCondition::VeryGood->value)
        ->set('form.edition', Edition::Unlimited->value)
        ->set('form.language', Language::French->value)
        ->set('form.photos', [UploadedFile::fake()->image('recto.jpg', 630, 880), UploadedFile::fake()->image('verso.jpg', 630, 880)])
        ->set('form.price', '120')
        ->set('form.shipping_method', ShippingMethod::TrackedLetter->value)
        ->call('save')
        ->assertHasNoErrors();

    $listing = Listing::sole();
    expect($listing->status)->toBe(ListingStatus::Available)->and($listing->price)->toBe(12_000);
    test()->get('/recherche?q=dracaufeu')->assertSee('Dracaufeu');

    // 2. L'acheteur passe au paiement : annonce réservée, montants figés côté serveur
    $checkout = app(StartCheckout::class)->handle($test->buyer, [$listing->id], [
        'first_name' => 'Jean', 'last_name' => 'Dupont', 'address' => '12 rue de la Paix',
        'postal_code' => '75002', 'city' => 'Paris', 'country' => 'FR',
    ]);

    expect($listing->fresh()->status)->toBe(ListingStatus::Reserved);
    // 120 € de cartes : au-delà de 100 €, colis assuré obligatoire (RG-15) ; frais 0,70 € + 5 % (RG-14)
    expect($checkout)->subtotal->toBe(12_000)->shipping_fee->toBe(600)->protection_fee->toBe(670)->total->toBe(13_270);

    // Un autre acheteur ne peut plus la payer : pas de double vente
    expect(fn () => app(StartCheckout::class)->handle(User::factory()->create(), [$listing->id], [
        'first_name' => 'Léa', 'last_name' => 'Martin', 'address' => '1 rue Neuve',
        'postal_code' => '69001', 'city' => 'Lyon', 'country' => 'FR',
    ]))->toThrow(ValidationException::class);

    // 3. Stripe confirme le paiement par webhook (RG-20) : la commande naît, l'annonce est vendue
    ProcessStripeEvent::dispatchSync('evt_journey_paid', 'checkout.session.completed', [
        'id' => 'cs_journey', 'object' => 'checkout.session', 'payment_status' => 'paid',
        'payment_intent' => 'pi_journey', 'metadata' => ['checkout_id' => (string) $checkout->id],
    ]);

    $order = Order::sole();
    expect($order)->status->toBe(OrderStatus::Paid)->total->toBe(13_270)->buyer_id->toBe($test->buyer->id)
        ->and($order->sellerPayout())->toBe(12_600) // prix + port (RG-17)
        ->and($listing->fresh()->status)->toBe(ListingStatus::Sold)
        ->and(Checkout::sole()->status)->toBe(CheckoutStatus::Paid);

    // 4. Le vendeur expédie dans les 5 jours, avec un numéro de suivi (RG-21)
    Volt::actingAs($test->seller)->test('orders.show', ['order' => $order])
        ->set('trackingNumber', 'CP123456789FR')
        ->call('ship')
        ->assertHasNoErrors();

    return $order->fresh();
}

test('parcours nominal : la réception confirmée verse prix + port au vendeur, la plateforme garde les frais', function () {
    $this->stripe->shouldReceive('transferToSeller')->once()
        ->withArgs(fn (Order $order, User $seller) => $seller->is($this->seller) && $order->sellerPayout() === 12_600)
        ->andReturn('tr_journey');
    $this->stripe->shouldNotReceive('refundOrder');

    $order = journeyUntilPaid($this);
    expect($order->status)->toBe(OrderStatus::Shipped);

    // 5. L'acheteur confirme la réception (RG-23) : fonds versés, commande terminée (RG-24)
    Volt::actingAs($this->buyer)->test('orders.show', ['order' => $order])->call('confirmReception');

    $order->refresh();
    expect($order)->status->toBe(OrderStatus::Completed)->stripe_transfer_id->toBe('tr_journey')
        ->and($order->received_at)->not->toBeNull()
        ->and($order->total - $order->sellerPayout())->toBe($order->protection_fee); // ce que garde la plateforme

    // Historique complet et tracé (date, auteur)
    expect($order->history()->orderBy('id')->pluck('to_status')->map->value->all())
        ->toBe(['paid', 'shipped', 'completed']);
});

test('parcours litige : la carte n\'est pas conforme, le modérateur rembourse intégralement l\'acheteur', function () {
    $this->stripe->shouldReceive('refundOrder')->once()->andReturn('re_journey');
    $this->stripe->shouldNotReceive('transferToSeller');

    $order = journeyUntilPaid($this);

    // 5. L'acheteur ouvre un litige : fonds gelés, plus de confirmation automatique (RG-25)
    Volt::actingAs($this->buyer)->test('disputes.create', ['order' => $order])
        ->set('reason', 'not_as_described')
        ->set('description', 'La carte reçue est pliée en deux, rien à voir avec les photos.')
        ->call('open')
        ->assertHasNoErrors();

    expect($order->fresh()->status)->toBe(OrderStatus::Disputed);
    $this->travel(8)->days();
    $this->artisan('orders:auto-confirm')->assertSuccessful();
    expect($order->fresh()->status)->toBe(OrderStatus::Disputed);

    // 6. Le modérateur tranche (RG-26) : remboursement, frais de protection compris
    Volt::actingAs($this->moderator)->test('disputes.show', ['dispute' => Dispute::sole()])
        ->set('decision', 'refund_buyer')
        ->set('justification', 'Photos de l\'acheteur probantes.')
        ->call('resolve')
        ->assertHasNoErrors();

    expect($order->fresh())->status->toBe(OrderStatus::Refunded)->stripe_refund_id->toBe('re_journey')->stripe_transfer_id->toBeNull();
});
