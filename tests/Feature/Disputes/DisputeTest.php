<?php

/*
 * Litiges et SAV (tâche n° 33, RG-25 à RG-27). Stripe est remplacé par une doublure.
 */

use App\Enums\DisputeDecision;
use App\Enums\DisputeStatus;
use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Enums\OrderStatus;
use App\Models\Dispute;
use App\Models\DisputeMessage;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\Order;
use App\Models\SupportRequest;
use App\Models\User;
use App\Notifications\DisputeOpened;
use App\Notifications\DisputeResolved;
use App\Notifications\SupportRequestReceived;
use App\Services\StripeConnect;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Livewire\Volt\Volt;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;

beforeEach(function () {
    Notification::fake();
    Storage::fake('local');

    $this->seller = User::factory()->seller()->create(['stripe_account_id' => 'acct_seller']);
    $this->buyer = User::factory()->create();
    $this->moderator = User::factory()->moderator()->create();
    $this->order = Order::factory()->shipped()->for($this->buyer, 'buyer')->create();
    Listing::factory()->for($this->seller, 'seller')->create(['status' => ListingStatus::Sold, 'order_id' => $this->order->id]);
});

/** Ouvre un litige par la page, comme l'acheteur. */
function openDispute(Order $order, User $buyer, array $photos = []): Dispute
{
    Volt::actingAs($buyer)->test('disputes.create', ['order' => $order])
        ->set('reason', 'not_as_described')
        ->set('description', 'La carte reçue a un pli au verso, absent des photos.')
        ->set('photos', $photos)
        ->call('open')
        ->assertHasNoErrors();

    return Dispute::sole();
}

test('l\'acheteur ouvre un litige : les fonds sont gelés et le vendeur prévenu (RG-25)', function () {
    $dispute = openDispute($this->order, $this->buyer, [UploadedFile::fake()->image('verso.jpg')]);

    expect($dispute->status)->toBe(DisputeStatus::Open)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Disputed)
        ->and($dispute->photos)->toHaveCount(1);
    Storage::disk('local')->assertExists($dispute->photos->first()->path);
    Notification::assertSentTo($this->seller, DisputeOpened::class);
});

test('un litige suspend la confirmation : ni l\'acheteur ni la tâche J+7 ne paient le vendeur', function () {
    openDispute($this->order, $this->buyer);
    $this->order->forceFill(['shipped_at' => now()->subDays(10)])->save();

    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('transferToSeller'));

    expect($this->buyer->can('confirmReception', $this->order->fresh()))->toBeFalse();
    $this->artisan('orders:auto-confirm')->assertSuccessful();
    expect($this->order->fresh()->status)->toBe(OrderStatus::Disputed);
});

test('pas de litige avant l\'expédition, ni deux fois, ni par un autre que l\'acheteur', function () {
    $paid = Order::factory()->for($this->buyer, 'buyer')->create();
    Volt::actingAs($this->buyer)->test('disputes.create', ['order' => $paid])->assertForbidden();

    Volt::actingAs($this->seller)->test('disputes.create', ['order' => $this->order])->assertForbidden();

    openDispute($this->order, $this->buyer);
    Volt::actingAs($this->buyer)->test('disputes.create', ['order' => $this->order->fresh()])->assertForbidden();
});

test('le motif et une description sont obligatoires, les photos sont des images de 5 Mo au plus', function () {
    Volt::actingAs($this->buyer)->test('disputes.create', ['order' => $this->order])
        ->set('reason', 'autre')
        ->set('description', 'court')
        ->set('photos', [UploadedFile::fake()->create('virus.exe', 10)])
        ->call('open')
        ->assertHasErrors(['reason', 'description', 'photos.0']);

    expect(Dispute::count())->toBe(0)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Shipped);
});

test('les photos du litige sont privées : seuls les participants et l\'équipe les voient', function () {
    $dispute = openDispute($this->order, $this->buyer, [UploadedFile::fake()->image('verso.jpg')]);
    $url = route('disputes.photo', [$dispute, $dispute->photos->first()]);

    $this->actingAs($this->seller)->get($url)->assertOk();
    $this->actingAs($this->moderator)->get($url)->assertOk();
    $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
});

test('acheteur, vendeur et modérateur échangent dans le litige ; un tiers n\'y accède pas', function () {
    $dispute = openDispute($this->order, $this->buyer);

    foreach ([$this->buyer, $this->seller, $this->moderator] as $user) {
        Volt::actingAs($user)->test('disputes.show', ['dispute' => $dispute])
            ->set('content', 'Message de '.$user->username)
            ->call('reply')
            ->assertHasNoErrors();
    }

    expect(DisputeMessage::count())->toBe(3);
    $this->actingAs(User::factory()->create())->get(route('disputes.show', $dispute))->assertForbidden();
});

test('le fil du litige est protégé contre le spam', function () {
    config(['marketplace.messages.per_minute' => 2]);
    $dispute = openDispute($this->order, $this->buyer);

    $component = Volt::actingAs($this->buyer)->test('disputes.show', ['dispute' => $dispute]);
    foreach ([1, 2] as $n) {
        $component->set('content', "Message {$n}")->call('reply')->assertHasNoErrors();
    }
    $component->set('content', 'Message 3')->call('reply')->assertHasErrors('content');

    expect(DisputeMessage::count())->toBe(2);
});

test('le modérateur rembourse l\'acheteur : décision tracée (RG-26)', function () {
    $dispute = openDispute($this->order, $this->buyer);

    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('refundOrder')->once()->andReturn('re_dispute');
        $stripe->shouldNotReceive('transferToSeller');
    });

    Volt::actingAs($this->moderator)->test('disputes.show', ['dispute' => $dispute])
        ->set('decision', 'refund_buyer')
        ->set('justification', 'Photos de l\'acheteur probantes : pli absent de l\'annonce.')
        ->call('resolve')
        ->assertHasNoErrors();

    $dispute->refresh();
    expect($dispute)
        ->status->toBe(DisputeStatus::Resolved)
        ->decision->toBe(DisputeDecision::RefundBuyer)
        ->moderator_id->toBe($this->moderator->id)
        ->and($dispute->resolved_at)->not->toBeNull()
        ->and($this->order->fresh())->status->toBe(OrderStatus::Refunded)->stripe_refund_id->toBe('re_dispute')
        ->and(ModerationLog::where('action', ModerationAction::DisputeResolved)->exists())->toBeTrue();
    Notification::assertSentTo([$this->buyer, $this->seller], DisputeResolved::class);
});

test('le modérateur verse au vendeur : la commande est terminée', function () {
    $dispute = openDispute($this->order, $this->buyer);

    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('transferToSeller')->once()->andReturn('tr_dispute');
        $stripe->shouldNotReceive('refundOrder');
    });

    Volt::actingAs($this->moderator)->test('disputes.show', ['dispute' => $dispute])
        ->set('decision', 'pay_seller')
        ->set('justification', 'Numéro de suivi : colis livré et signé.')
        ->call('resolve');

    expect($dispute->fresh()->decision)->toBe(DisputeDecision::PaySeller)
        ->and($this->order->fresh())->status->toBe(OrderStatus::Completed)->stripe_transfer_id->toBe('tr_dispute');
});

test('si Stripe échoue, le litige reste ouvert et la commande en litige', function () {
    $dispute = openDispute($this->order, $this->buyer);

    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('refundOrder')
        ->andThrow(new ApiConnectionException('KO')));

    Volt::actingAs($this->moderator)->test('disputes.show', ['dispute' => $dispute])
        ->set('decision', 'refund_buyer')
        ->set('justification', 'Justification suffisante.')
        ->call('resolve')
        ->assertSet('noticeIsError', true);

    expect($dispute->fresh()->status)->toBe(DisputeStatus::Open)
        ->and($this->order->fresh()->status)->toBe(OrderStatus::Disputed)
        ->and(ModerationLog::count())->toBe(0);
});

test('seule l\'équipe tranche, avec une justification', function () {
    $dispute = openDispute($this->order, $this->buyer);

    Volt::actingAs($this->buyer)->test('disputes.show', ['dispute' => $dispute])
        ->set('decision', 'refund_buyer')->set('justification', 'Je décide moi-même.')
        ->call('resolve')->assertForbidden();

    Volt::actingAs($this->moderator)->test('disputes.show', ['dispute' => $dispute])
        ->set('decision', 'refund_buyer')->set('justification', '')
        ->call('resolve')->assertHasErrors('justification');
});

test('le back-office liste les litiges ouverts', function () {
    openDispute($this->order, $this->buyer);

    $this->actingAs($this->moderator)->get(route('backoffice.disputes'))
        ->assertOk()
        ->assertSee('Commande n° '.$this->order->id);
});

describe('SAV (RG-27)', function () {
    test('un visiteur envoie une réclamation : enregistrée et transmise à l\'adresse du SAV', function () {
        $this->get(route('contact'))->assertOk()->assertSee(config('marketplace.support.email'));

        Volt::test('support.contact')
            ->set('name', 'Jean Dupont')
            ->set('email', 'jean@example.com')
            ->set('subject', 'Question sur les frais')
            ->set('message', 'Bonjour, comment sont calculés les frais de protection ?')
            ->call('send')
            ->assertHasNoErrors()
            ->assertSet('sent', true);

        expect(SupportRequest::sole())->user_id->toBeNull()->order_id->toBeNull();
        Notification::assertSentTo(new AnonymousNotifiable, SupportRequestReceived::class,
            fn ($n, $channels, $notifiable) => $notifiable->routes['mail'] === config('marketplace.support.email'));
    });

    test('un utilisateur rattache une de ses commandes, pas celle d\'un autre', function () {
        $other = Order::factory()->create();

        Volt::actingAs($this->buyer)->test('support.contact')
            ->set('subject', 'Colis abîmé')
            ->set('message', 'Le colis est arrivé ouvert, que dois-je faire ?')
            ->set('orderId', (string) $other->id)
            ->call('send')
            ->assertHasErrors('orderId')
            ->set('orderId', (string) $this->order->id)
            ->call('send')
            ->assertHasNoErrors();

        expect(SupportRequest::sole())->order_id->toBe($this->order->id)->user_id->toBe($this->buyer->id);
    });

    test('le champ piège bloque les robots sans le leur dire', function () {
        Volt::test('support.contact')
            ->set('name', 'Bot')->set('email', 'bot@example.com')->set('subject', 'Promo')
            ->set('message', 'Achetez nos produits miracles dès maintenant !')
            ->set('website', 'https://spam.example')
            ->call('send')
            ->assertSet('sent', true);

        expect(SupportRequest::count())->toBe(0);
    });

    test('l\'équipe suit les réclamations dans le back-office', function () {
        Volt::test('support.contact')
            ->set('name', 'Jean')->set('email', 'jean@example.com')->set('subject', 'Question précise')
            ->set('message', 'Bonjour, une question sur mon compte vendeur.')
            ->call('send');
        $request = SupportRequest::sole();

        Volt::actingAs($this->moderator)->test('backoffice.support')
            ->assertSee('Question précise')
            ->call('close', $request->id);

        expect($request->fresh()->status)->toBe('closed');
    });
});
