<?php

/*
 * Réception du webhook Stripe (tâche n° 22, RG-20) : POST /api/webhooks/stripe.
 * La requête n'a pas de jeton CSRF : elle est authentifiée par sa signature (en-tête Stripe-Signature),
 * un HMAC-SHA256 du contenu calculé avec le secret partagé STRIPE_WEBHOOK_SECRET.
 * Le contrôleur vérifie la signature, enregistre l'événement (idempotence) et confie le traitement à la queue.
 */

use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;

const WEBHOOK_TEST_SECRET = 'whsec_test_secret';

/** Un événement Stripe au format JSON qu'envoie Stripe. */
function stripeEventPayload(string $id = 'evt_test_1', string $type = 'checkout.session.completed'): array
{
    return [
        'id' => $id,
        'object' => 'event',
        'type' => $type,
        'created' => time(),
        'data' => ['object' => ['id' => 'cs_test_123', 'object' => 'checkout.session', 'payment_status' => 'paid']],
    ];
}

/**
 * Envoie l'événement comme le ferait Stripe : en-tête « t=<horodatage>,v1=<HMAC du "t.contenu"> ».
 * $secret différent de celui de l'application = un faux Stripe qui ne connaît pas le secret.
 */
function postStripeWebhook($test, array $event, string $secret = WEBHOOK_TEST_SECRET, bool $signed = true): TestResponse
{
    $payload = json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", $secret);

    $headers = ['CONTENT_TYPE' => 'application/json'];
    if ($signed) {
        $headers['HTTP_STRIPE_SIGNATURE'] = "t={$timestamp},v1={$signature}";
    }

    return $test->call('POST', '/api/webhooks/stripe', server: $headers, content: $payload);
}

beforeEach(function () {
    config(['services.stripe.webhook_secret' => WEBHOOK_TEST_SECRET]);
    Queue::fake();
});

test('un événement correctement signé est accepté, enregistré et confié à la queue', function () {
    postStripeWebhook($this, stripeEventPayload())->assertSuccessful();

    expect(StripeEvent::find('evt_test_1'))->type->toBe('checkout.session.completed');

    Queue::assertPushed(ProcessStripeEvent::class, 1);
});

test('la route n\'exige pas de jeton CSRF : Stripe ne peut pas en avoir', function () {
    // Pas de session ni de jeton dans la requête : seule la signature compte
    postStripeWebhook($this, stripeEventPayload())->assertSuccessful();
});

test('une signature fausse est refusée (400) sans rien enregistrer', function () {
    postStripeWebhook($this, stripeEventPayload(), secret: 'whsec_pirate')->assertStatus(400);

    expect(StripeEvent::count())->toBe(0);
    Queue::assertNothingPushed();
});

test('une requête sans signature est refusée (400)', function () {
    postStripeWebhook($this, stripeEventPayload(), signed: false)->assertStatus(400);

    Queue::assertNothingPushed();
});

test('un contenu modifié après signature est refusé (400)', function () {
    $event = stripeEventPayload();
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.".json_encode($event), WEBHOOK_TEST_SECRET);

    // Quelqu'un intercepte la requête et change l'événement en gardant la signature d'origine
    $event['data']['object']['payment_status'] = 'paid_by_attacker';

    $this->call('POST', '/api/webhooks/stripe', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
    ], content: json_encode($event))->assertStatus(400);

    Queue::assertNothingPushed();
});

test('un événement reçu deux fois n\'est traité qu\'une fois (idempotence)', function () {
    postStripeWebhook($this, stripeEventPayload())->assertSuccessful();
    // Stripe renvoie le même événement (il n'a pas reçu notre réponse à temps) : on répond 2xx sans le retraiter,
    // sinon Stripe continuerait de réessayer pendant 3 jours
    postStripeWebhook($this, stripeEventPayload())->assertSuccessful();

    expect(StripeEvent::count())->toBe(1);
    Queue::assertPushed(ProcessStripeEvent::class, 1);
});

test('deux événements différents sont traités tous les deux', function () {
    postStripeWebhook($this, stripeEventPayload('evt_test_1'))->assertSuccessful();
    postStripeWebhook($this, stripeEventPayload('evt_test_2', 'checkout.session.expired'))->assertSuccessful();

    Queue::assertPushed(ProcessStripeEvent::class, 2);
});
