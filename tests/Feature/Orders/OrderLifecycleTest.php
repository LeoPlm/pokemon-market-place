<?php

/*
 * Cycle de vie de la commande et séquestre (tâche n° 23, RG-21 à RG-24).
 * Stripe est remplacé par une doublure : on vérifie que le bon appel (transfert ou remboursement) est fait,
 * et qu'en cas d'échec de Stripe la commande ne change pas.
 */

use App\Actions\Checkout\CompleteCheckout;
use App\Actions\Orders\ConfirmReception;
use App\Actions\Orders\RefundOrder;
use App\Enums\CheckoutStatus;
use App\Enums\ListingStatus;
use App\Enums\OrderStatus;
use App\Exceptions\InvalidOrderTransition;
use App\Models\Checkout;
use App\Models\Dispute;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use App\Notifications\FundsReleased;
use App\Notifications\OrderRefunded;
use App\Notifications\OrderShipped;
use App\Services\StripeConnect;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;

/** Une commande de 2 cartes (20 € + 30 €, port 2 €) vendue par $seller. */
function orderSoldBy(User $seller, ?Order $order = null): Order
{
    $order ??= Order::factory()->create();
    $order->forceFill(['subtotal' => 5_000, 'shipping_fee' => 200, 'protection_fee' => 320, 'total' => 5_520])->save();

    Listing::factory()->for($seller, 'seller')->count(2)
        ->sequence(['price' => 2_000], ['price' => 3_000])
        ->create(['status' => ListingStatus::Sold, 'order_id' => $order->id]);

    return $order->fresh();
}

beforeEach(function () {
    Notification::fake();

    $this->seller = User::factory()->seller()->create(['stripe_account_id' => 'acct_test_seller']);
    $this->buyer = User::factory()->create();
});

describe('machine à états', function () {
    test('seules les transitions du cycle de vie sont permises', function () {
        expect(OrderStatus::Paid->canTransitionTo(OrderStatus::Shipped))->toBeTrue()
            ->and(OrderStatus::Paid->canTransitionTo(OrderStatus::Refunded))->toBeTrue()
            ->and(OrderStatus::Paid->canTransitionTo(OrderStatus::Completed))->toBeFalse()
            ->and(OrderStatus::Shipped->canTransitionTo(OrderStatus::Completed))->toBeTrue()
            ->and(OrderStatus::Shipped->canTransitionTo(OrderStatus::Disputed))->toBeTrue()
            ->and(OrderStatus::Shipped->canTransitionTo(OrderStatus::Refunded))->toBeFalse()
            ->and(OrderStatus::Disputed->canTransitionTo(OrderStatus::Refunded))->toBeTrue()
            ->and(OrderStatus::Disputed->canTransitionTo(OrderStatus::Completed))->toBeTrue()
            ->and(OrderStatus::Completed->allowedTransitions())->toBe([])
            ->and(OrderStatus::Refunded->allowedTransitions())->toBe([]);
    });

    test('une transition interdite est refusée et ne change rien', function () {
        $order = Order::factory()->create();

        expect(fn () => $order->transitionTo(OrderStatus::Completed))->toThrow(InvalidOrderTransition::class);
        expect($order->fresh()->status)->toBe(OrderStatus::Paid)
            ->and($order->history()->count())->toBe(0);
    });

    test('chaque transition est tracée avec sa date, son auteur et son motif', function () {
        $order = Order::factory()->create();

        $order->transitionTo(OrderStatus::Shipped, $this->seller, null, ['tracking_number' => 'ABC123', 'shipped_at' => now()]);

        $change = $order->history()->sole();
        expect($change)
            ->from_status->toBe(OrderStatus::Paid)
            ->to_status->toBe(OrderStatus::Shipped)
            ->user_id->toBe($this->seller->id)
            ->and($change->created_at)->not->toBeNull()
            ->and($order->fresh()->tracking_number)->toBe('ABC123');
    });

    test('une transition basée sur un statut périmé échoue (deux actions simultanées)', function () {
        $order = Order::factory()->shipped()->create();
        $stale = Order::find($order->id);

        $order->transitionTo(OrderStatus::Disputed);

        expect(fn () => $stale->transitionTo(OrderStatus::Completed))->toThrow(InvalidOrderTransition::class);
        expect($order->fresh()->status)->toBe(OrderStatus::Disputed);
    });
});

describe('expédition (RG-21)', function () {
    test('le vendeur expédie avec un numéro de suivi, l\'acheteur est prévenu', function () {
        $order = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());

        Volt::actingAs($this->seller)->test('orders.show', ['order' => $order])
            ->set('trackingNumber', '6a123456789')
            ->call('ship')
            ->assertHasNoErrors();

        $order->refresh();
        expect($order)
            ->status->toBe(OrderStatus::Shipped)
            ->tracking_number->toBe('6A123456789')
            ->and($order->shipped_at)->not->toBeNull();
        Notification::assertSentTo($this->buyer, OrderShipped::class);
    });

    test('le numéro de suivi est obligatoire', function () {
        $order = orderSoldBy($this->seller);

        Volt::actingAs($this->seller)->test('orders.show', ['order' => $order])
            ->set('trackingNumber', '')
            ->call('ship')
            ->assertHasErrors('trackingNumber');

        expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    });

    test('l\'acheteur ne peut pas marquer sa commande comme expédiée', function () {
        $order = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());

        Volt::actingAs($this->buyer)->test('orders.show', ['order' => $order])
            ->set('trackingNumber', '6A123456789')
            ->call('ship')
            ->assertForbidden();

        expect($order->fresh()->status)->toBe(OrderStatus::Paid);
    });
});

describe('confirmation de réception et versement au vendeur (RG-23, RG-24)', function () {
    test('l\'acheteur confirme : le vendeur reçoit prix + port par un transfert Stripe', function () {
        $order = orderSoldBy($this->seller, Order::factory()->shipped()->for($this->buyer, 'buyer')->create());

        $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($order) {
            $stripe->shouldReceive('transferToSeller')->once()
                ->withArgs(fn (Order $o, User $seller) => $o->is($order) && $seller->is($this->seller) && $o->sellerPayout() === 5_200)
                ->andReturn('tr_test_1');
        });

        Volt::actingAs($this->buyer)->test('orders.show', ['order' => $order])->call('confirmReception');

        $order->refresh();
        expect($order)
            ->status->toBe(OrderStatus::Completed)
            ->stripe_transfer_id->toBe('tr_test_1')
            ->and($order->received_at)->not->toBeNull()
            ->and($order->closed_at)->not->toBeNull()
            ->and($order->history()->latest('id')->first()->user_id)->toBe($this->buyer->id);
        Notification::assertSentTo($this->seller, FundsReleased::class);
    });

    test('si Stripe échoue, la commande reste expédiée et rien n\'est versé', function () {
        $order = orderSoldBy($this->seller, Order::factory()->shipped()->for($this->buyer, 'buyer')->create());

        $this->mock(StripeConnect::class, function (MockInterface $stripe) {
            $stripe->shouldReceive('transferToSeller')->andThrow(new ApiConnectionException('Stripe indisponible'));
        });

        Volt::actingAs($this->buyer)->test('orders.show', ['order' => $order])
            ->call('confirmReception')
            ->assertSet('noticeIsError', true);

        expect($order->fresh())
            ->status->toBe(OrderStatus::Shipped)
            ->stripe_transfer_id->toBeNull();
        Notification::assertNothingSent();
    });

    test('le vendeur ne peut pas confirmer la réception à la place de l\'acheteur', function () {
        $order = orderSoldBy($this->seller, Order::factory()->shipped()->for($this->buyer, 'buyer')->create());

        Volt::actingAs($this->seller)->test('orders.show', ['order' => $order])
            ->call('confirmReception')
            ->assertForbidden();
    });

    test('une commande déjà terminée n\'est pas versée deux fois', function () {
        $order = orderSoldBy($this->seller, Order::factory()->completed()->create());

        $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('transferToSeller'));

        expect(app(ConfirmReception::class)->handle($order))->toBeFalse();
    });
});

describe('annulation et remboursement (RG-21, RG-22)', function () {
    test('le vendeur annule avant l\'expédition : l\'acheteur est intégralement remboursé', function () {
        $order = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());

        $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($order) {
            $stripe->shouldReceive('refundOrder')->once()->withArgs(fn (Order $o) => $o->is($order))->andReturn('re_test_1');
        });

        Volt::actingAs($this->seller)->test('orders.show', ['order' => $order])->call('cancel');

        expect($order->fresh())
            ->status->toBe(OrderStatus::Refunded)
            ->stripe_refund_id->toBe('re_test_1');
        Notification::assertSentTo([$this->buyer, $this->seller], OrderRefunded::class);
    });

    test('l\'acheteur ne peut pas annuler après le paiement', function () {
        $order = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());

        Volt::actingAs($this->buyer)->test('orders.show', ['order' => $order])->call('cancel')->assertForbidden();
    });

    test('le vendeur ne peut plus annuler une commande expédiée', function () {
        $order = orderSoldBy($this->seller, Order::factory()->shipped()->create());

        Volt::actingAs($this->seller)->test('orders.show', ['order' => $order])->call('cancel')->assertForbidden();
    });
});

describe('tâches planifiées', function () {
    test('RG-21 : une commande non expédiée après 5 jours est annulée et remboursée', function () {
        $late = orderSoldBy($this->seller, Order::factory()->create(['paid_at' => now()->subDays(5)->subMinute()]));
        $onTime = orderSoldBy($this->seller, Order::factory()->create(['paid_at' => now()->subDays(4)]));

        $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($late) {
            $stripe->shouldReceive('refundOrder')->once()->withArgs(fn (Order $o) => $o->is($late))->andReturn('re_auto');
        });

        $this->artisan('orders:cancel-unshipped')->assertSuccessful();

        expect($late->fresh()->status)->toBe(OrderStatus::Refunded)
            ->and($late->history()->latest('id')->first()->user_id)->toBeNull() // action automatique
            ->and($onTime->fresh()->status)->toBe(OrderStatus::Paid);
    });

    test('RG-23 : la réception est confirmée 7 jours après l\'expédition, sauf litige (RG-25)', function () {
        $shipped = orderSoldBy($this->seller, Order::factory()->shipped()->create(['shipped_at' => now()->subDays(7)->subMinute()]));
        $recent = orderSoldBy($this->seller, Order::factory()->shipped()->create(['shipped_at' => now()->subDays(6)]));
        $disputed = orderSoldBy($this->seller, Order::factory()->disputed()->create(['shipped_at' => now()->subDays(10)]));

        $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($shipped) {
            $stripe->shouldReceive('transferToSeller')->once()->withArgs(fn (Order $o) => $o->is($shipped))->andReturn('tr_auto');
        });

        $this->travel(1)->seconds();
        $this->artisan('orders:auto-confirm')->assertSuccessful();

        expect($shipped->fresh()->status)->toBe(OrderStatus::Completed)
            ->and($recent->fresh()->status)->toBe(OrderStatus::Shipped)
            ->and($disputed->fresh()->status)->toBe(OrderStatus::Disputed);
    });

    test('une erreur Stripe sur une commande n\'empêche pas de traiter les suivantes', function () {
        $first = orderSoldBy($this->seller, Order::factory()->create(['paid_at' => now()->subDays(6)]));
        $second = orderSoldBy($this->seller, Order::factory()->create(['paid_at' => now()->subDays(6)]));

        $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($first) {
            $stripe->shouldReceive('refundOrder')
                ->andReturnUsing(fn (Order $o) => $o->is($first) ? throw new ApiConnectionException('KO') : 're_ok');
        });

        $this->artisan('orders:cancel-unshipped')->assertSuccessful();

        expect($first->fresh()->status)->toBe(OrderStatus::Paid)
            ->and($second->fresh()->status)->toBe(OrderStatus::Refunded);
    });
});

describe('pages', function () {
    test('un tiers ne voit pas la commande', function () {
        $order = orderSoldBy($this->seller);

        $this->actingAs(User::factory()->create())->get(route('orders.show', $order))->assertForbidden();
    });

    test('l\'acheteur, le vendeur et un modérateur voient la commande', function () {
        $order = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());

        foreach ([$this->buyer, $this->seller, User::factory()->moderator()->create()] as $user) {
            $this->actingAs($user)->get(route('orders.show', $order))->assertOk()->assertSee('Commande n° '.$order->id);
        }
    });

    test('« Mes achats » ne montre que les commandes de l\'acheteur', function () {
        $mine = orderSoldBy($this->seller, Order::factory()->for($this->buyer, 'buyer')->create());
        $other = orderSoldBy($this->seller);

        $this->actingAs($this->buyer)->get(route('orders.purchases'))
            ->assertOk()
            ->assertSee(route('orders.show', $mine))
            ->assertDontSee(route('orders.show', $other));
    });

    test('« Mes ventes » affiche le solde en attente et versé (RG-17)', function () {
        orderSoldBy($this->seller, Order::factory()->shipped()->create()); // 52 € en attente
        orderSoldBy($this->seller, Order::factory()->completed()->create()); // 52 € versés
        orderSoldBy(User::factory()->seller()->create(), Order::factory()->completed()->create()); // pas à lui

        Volt::actingAs($this->seller)->test('orders.sales')
            ->assertSet('balance', ['pending' => 5_200, 'paid' => 5_200, 'toShip' => 0]);
    });

    test('l\'acheteur voit le bouton d\'ouverture de litige seulement si c\'est permis', function () {
        $order = orderSoldBy($this->seller, Order::factory()->shipped()->for($this->buyer, 'buyer')->create());

        expect($this->buyer->can('create', [Dispute::class, $order]))->toBeTrue();
        $order->transitionTo(OrderStatus::Completed);
        expect($this->buyer->can('create', [Dispute::class, $order->fresh()]))->toBeFalse();
    });
});

test('un paiement arrivé après la libération de sa réservation est remboursé', function () {
    $checkout = Checkout::factory()->for($this->buyer, 'buyer')->create([
        'status' => CheckoutStatus::Expired,
        'stripe_checkout_session_id' => 'cs_late',
    ]);

    $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($checkout) {
        $stripe->shouldReceive('refundPayment')->once()->with('pi_late', 'refund-late-'.$checkout->id, Mockery::any())->andReturn('re_late');
    });

    expect(app(CompleteCheckout::class)->handle('cs_late', 'pi_late'))->toBeNull()
        ->and(Order::count())->toBe(0);
});

test('RefundOrder est idempotent', function () {
    $order = orderSoldBy($this->seller, Order::factory()->refunded()->create());

    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('refundOrder'));

    expect(app(RefundOrder::class)->handle($order, null, 'test'))->toBeFalse();
});
