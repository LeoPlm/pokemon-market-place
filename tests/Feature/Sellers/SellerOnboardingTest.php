<?php

/*
 * Activation du compte vendeur Stripe Connect (RG-02, tâche n° 20).
 * Stripe est remplacé par une doublure : $this->mock(StripeConnect::class) dit au conteneur de Laravel
 * « quand quelqu'un demande StripeConnect, donne-lui ce faux objet ». Aucun test n'appelle le vrai Stripe.
 */

use App\Models\Listing;
use App\Models\User;
use App\Services\StripeConnect;
use Livewire\Volt\Volt;
use Mockery\MockInterface;
use Stripe\Exception\ApiConnectionException;

/** Adresse du formulaire Stripe renvoyée par la doublure. */
function stripeOnboardingUrl(): string
{
    return 'https://connect.stripe.com/setup/e/acct_test/abc';
}

test('un visiteur est renvoyé vers la connexion', function () {
    $this->get(route('settings.seller'))->assertRedirect(route('login'));
});

test('un email non vérifié doit d\'abord être vérifié (RG-01)', function () {
    $this->actingAs(User::factory()->unverified()->create())
        ->get(route('settings.seller'))
        ->assertRedirect(route('verification.notice'));
});

test('un acheteur voit le bouton pour activer son compte vendeur', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('settings.seller'))
        ->assertOk()
        ->assertSee('Activer mon compte vendeur');
});

test('activer crée le compte Stripe une seule fois et envoie vers le formulaire Stripe', function () {
    $user = User::factory()->create();

    $this->mock(StripeConnect::class, function (MockInterface $stripe) use ($user) {
        // once() : un deuxième clic ne doit pas créer un deuxième compte chez Stripe
        $stripe->shouldReceive('createAccount')->once()->withArgs(fn (User $u) => $u->is($user))->andReturn('acct_test');
        $stripe->shouldReceive('onboardingUrl')->twice()->with('acct_test')->andReturn(stripeOnboardingUrl());
        $stripe->shouldReceive('isActive')->andReturnFalse(); // relu à l'affichage, inscription pas encore faite
    });

    $this->actingAs($user);
    Volt::test('settings.seller')->call('startOnboarding')->assertRedirect(stripeOnboardingUrl());
    Volt::test('settings.seller')->call('startOnboarding')->assertRedirect(stripeOnboardingUrl());

    // Le compte existe, mais il n'est pas actif tant que Stripe ne l'a pas validé
    expect($user->fresh())
        ->stripe_account_id->toBe('acct_test')
        ->stripe_account_active->toBeFalse();
});

test('une inscription commencée se reprend', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('isActive')->once()->andReturnFalse());

    $this->actingAs($user)
        ->get(route('settings.seller'))
        ->assertSee('Inscription à terminer')
        ->assertSee('Reprendre mon inscription');
});

test('Stripe a fini sa vérification après le retour : recharger la page suffit à activer le compte', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('isActive')->once()->with('acct_test')->andReturnTrue());

    $this->actingAs($user)
        ->get(route('settings.seller'))
        ->assertSee('Compte vendeur activé');

    expect($user->fresh()->stripe_account_active)->toBeTrue();
});

test('un compte déjà actif ne rappelle pas Stripe à chaque affichage', function () {
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('isActive'));

    $this->actingAs(User::factory()->seller()->create())->get(route('settings.seller'))->assertOk();
});

test('un vendeur activé le voit et accède au formulaire d\'annonce', function () {
    $this->actingAs(User::factory()->seller()->create())
        ->get(route('settings.seller'))
        ->assertSee('Compte vendeur activé')
        ->assertSee(route('listings.create'));
});

test('un compte suspendu ou de l\'équipe ne peut pas devenir vendeur', function (string $state) {
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('createAccount', 'onboardingUrl'));

    $this->actingAs(User::factory()->{$state}()->create());

    $this->get(route('settings.seller'))->assertSee('La vente n\'est pas disponible pour ce compte.');
    Volt::test('settings.seller')->call('startOnboarding')->assertForbidden();
})->with(['suspended', 'moderator', 'admin']);

test('le retour de Stripe relit l\'état du compte : activé, le vendeur peut publier', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('isActive')->once()->with('acct_test')->andReturnTrue());

    $this->actingAs($user)
        ->get(route('seller.onboarding.return'))
        ->assertRedirect(route('settings.seller'))
        ->assertSessionHas('status', 'Votre compte vendeur est activé : vous pouvez publier une annonce.');

    expect($user->fresh()->stripe_account_active)->toBeTrue()
        ->and($user->fresh()->can('create', Listing::class))->toBeTrue();
});

test('ouvrir l\'adresse de retour à la main ne suffit pas : Stripe a le dernier mot', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('isActive')->andReturnFalse());

    // Paramètre inventé : il n'est jamais lu
    $this->actingAs($user)->get(route('seller.onboarding.return', ['active' => 1]))->assertRedirect(route('settings.seller'));

    expect($user->fresh()->stripe_account_active)->toBeFalse()
        ->and($user->fresh()->can('create', Listing::class))->toBeFalse();
});

test('un compte que Stripe désactive perd le droit de publier', function () {
    $seller = User::factory()->seller()->create();
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldReceive('isActive')->andReturnFalse());

    $this->actingAs($seller)->get(route('seller.onboarding.return'));

    expect($seller->fresh()->stripe_account_active)->toBeFalse();
});

test('retour sans compte Stripe : rien à relire', function () {
    $user = User::factory()->create();
    $this->mock(StripeConnect::class, fn (MockInterface $stripe) => $stripe->shouldNotReceive('isActive'));

    $this->actingAs($user)->get(route('seller.onboarding.return'))->assertRedirect(route('settings.seller'));

    expect($user->fresh()->stripe_account_active)->toBeFalse();
});

test('lien expiré : un nouveau lien est généré pour le même compte', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldNotReceive('createAccount');
        $stripe->shouldReceive('onboardingUrl')->once()->with('acct_test')->andReturn(stripeOnboardingUrl());
    });

    $this->actingAs($user)->get(route('seller.onboarding.refresh'))->assertRedirect(stripeOnboardingUrl());
});

test('Stripe indisponible : un message clair, pas une page d\'erreur', function () {
    $user = User::factory()->create(['stripe_account_id' => 'acct_test']);
    $this->mock(StripeConnect::class, function (MockInterface $stripe) {
        $stripe->shouldReceive('onboardingUrl', 'isActive')->andThrow(ApiConnectionException::factory('Délai dépassé'));
    });

    $this->actingAs($user);
    Volt::test('settings.seller')->call('startOnboarding')->assertSee('Stripe est momentanément indisponible.');
    $this->get(route('seller.onboarding.return'))->assertRedirect(route('settings.seller'))->assertSessionHas('error');
});

test('les champs Stripe ne se remplissent jamais depuis un formulaire', function () {
    $user = (new User)->fill(['stripe_account_id' => 'acct_pirate', 'stripe_account_active' => true]);

    expect($user->stripe_account_id)->toBeNull()
        ->and($user->stripe_account_active)->toBeNull();
});
