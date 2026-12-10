<?php

/*
 * Back-office de modération (tâche n° 31) : accès réservé, masquage avec motif (RG-12), signalements (US-20),
 * suspension (US-23), rôles (US-24), tableau de bord (US-25) et journal.
 */

use App\Enums\ListingStatus;
use App\Enums\ModerationAction;
use App\Enums\ReportStatus;
use App\Enums\UserRole;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\Order;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ContentHidden;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();
    $this->moderator = User::factory()->moderator()->create();
});

test('le back-office est réservé à l\'équipe non suspendue', function (string $route) {
    $this->get(route($route))->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create())->get(route($route))->assertForbidden();
    $this->actingAs(User::factory()->moderator()->suspended()->create())->get(route($route))->assertForbidden();
    $this->actingAs($this->moderator)->get(route($route))->assertOk();
    $this->actingAs(User::factory()->admin()->create())->get(route($route))->assertOk();
})->with(['backoffice.dashboard', 'backoffice.reports', 'backoffice.hidden', 'backoffice.users', 'backoffice.logs']);

test('masquer une annonce signalée : motif envoyé au vendeur, signalements sanctionnés, action journalisée', function () {
    $listing = Listing::factory()->create();
    $reports = Report::factory()->for($listing)->count(2)->create();

    Volt::actingAs($this->moderator)->test('backoffice.reports-table')
        ->call('startHiding', $reports[0]->id)
        ->set('reason', 'Photos ne correspondant pas à la carte')
        ->call('hide')
        ->assertHasNoErrors();

    expect($listing->fresh()->status)->toBe(ListingStatus::Hidden)
        ->and($reports->map(fn (Report $r) => $r->fresh()->status)->unique()->all())->toBe([ReportStatus::ActionTaken]);

    $log = ModerationLog::sole();
    expect($log)
        ->action->toBe(ModerationAction::ListingHidden)
        ->moderator_id->toBe($this->moderator->id)
        ->reason->toBe('Photos ne correspondant pas à la carte')
        ->and($log->subject->is($listing))->toBeTrue();
    Notification::assertSentTo($listing->seller, ContentHidden::class, fn (ContentHidden $n) => $n->reason === 'Photos ne correspondant pas à la carte');
});

test('masquer demande un motif', function () {
    $report = Report::factory()->create();

    Volt::actingAs($this->moderator)->test('backoffice.reports-table')
        ->call('startHiding', $report->id)
        ->set('reason', '')
        ->call('hide')
        ->assertHasErrors('reason');

    expect($report->listing->fresh()->status)->toBe(ListingStatus::Available);
});

test('masquer un commentaire signalé, puis le réafficher', function () {
    $comment = Comment::factory()->create();
    $report = Report::factory()->forComment($comment)->create();

    Volt::actingAs($this->moderator)->test('backoffice.reports-table')
        ->call('startHiding', $report->id)
        ->set('reason', 'Propos insultants')
        ->call('hide');

    expect($comment->fresh())->is_hidden->toBeTrue()->hidden_reason->toBe('Propos insultants');
    Notification::assertSentTo($comment->user, ContentHidden::class);

    Volt::actingAs($this->moderator)->test('backoffice.hidden')
        ->assertSee('Propos insultants')
        ->call('restoreComment', $comment->id);

    expect($comment->fresh()->is_hidden)->toBeFalse()
        ->and(ModerationLog::where('action', ModerationAction::CommentUnhidden)->exists())->toBeTrue();
});

test('réafficher une annonce masquée la remet en vente', function () {
    $listing = Listing::factory()->hidden()->create();

    Volt::actingAs($this->moderator)->test('backoffice.hidden')->call('restoreListing', $listing->id);

    expect($listing->fresh()->status)->toBe(ListingStatus::Available);
});

test('une annonce en cours de paiement ne peut pas être masquée', function () {
    $listing = Listing::factory()->reserved()->create();
    $report = Report::factory()->for($listing)->create();

    Volt::actingAs($this->moderator)->test('backoffice.reports-table')
        ->call('startHiding', $report->id)
        ->set('reason', 'Contrefaçon manifeste')
        ->call('hide')
        ->assertForbidden();

    expect($listing->fresh()->status)->toBe(ListingStatus::Reserved);
});

test('classer un signalement sans suite', function () {
    $report = Report::factory()->create();

    Volt::actingAs($this->moderator)->test('backoffice.reports-table')->call('dismiss', $report->id);

    expect($report->fresh()->status)->toBe(ReportStatus::Dismissed)
        ->and($report->listing->fresh()->status)->toBe(ListingStatus::Available)
        ->and(ModerationLog::sole()->action)->toBe(ModerationAction::ReportDismissed);
});

test('un utilisateur ne peut pas traiter un signalement', function () {
    $report = Report::factory()->create();

    Volt::actingAs(User::factory()->create())->test('backoffice.reports-table')
        ->call('dismiss', $report->id)
        ->assertForbidden();
});

test('suspendre un utilisateur avec un motif, puis le réactiver (US-23)', function () {
    $user = User::factory()->create();

    Volt::actingAs($this->moderator)->test('backoffice.users')
        ->call('startSuspending', $user->id)
        ->set('reason', 'Tentatives d\'arnaque répétées')
        ->call('suspend')
        ->assertHasNoErrors();

    expect($user->fresh()->isSuspended())->toBeTrue()
        ->and(ModerationLog::sole()->reason)->toBe('Tentatives d\'arnaque répétées');

    Volt::actingAs($this->moderator)->test('backoffice.users')->call('unsuspend', $user->id);
    expect($user->fresh()->isSuspended())->toBeFalse();
});

test('un modérateur ne suspend pas un autre modérateur', function () {
    $other = User::factory()->moderator()->create();

    Volt::actingAs($this->moderator)->test('backoffice.users')
        ->call('startSuspending', $other->id)
        ->set('reason', 'Raison quelconque')
        ->call('suspend')
        ->assertForbidden();
});

test('seul l\'administrateur change les rôles, et jamais vers administrateur (US-24)', function () {
    $admin = User::factory()->admin()->create();
    $user = User::factory()->create();

    Volt::actingAs($this->moderator)->test('backoffice.users')
        ->call('changeRole', $user->id, 'moderator')
        ->assertForbidden();

    Volt::actingAs($admin)->test('backoffice.users')
        ->call('changeRole', $user->id, 'admin')
        ->assertHasErrors('role');
    expect($user->fresh()->role)->toBe(UserRole::User);

    Volt::actingAs($admin)->test('backoffice.users')->call('changeRole', $user->id, 'moderator');
    expect($user->fresh()->role)->toBe(UserRole::Moderator)
        ->and(ModerationLog::sole()->reason)->toBe('Utilisateur → Modérateur');
});

test('la recherche d\'utilisateurs filtre par pseudo ou email', function () {
    User::factory()->create(['username' => 'sacha_92']);
    User::factory()->create(['username' => 'ondine_75']);

    Volt::actingAs($this->moderator)->test('backoffice.users')
        ->set('search', 'sacha')
        ->assertSee('sacha_92')
        ->assertDontSee('ondine_75');
});

test('le tableau de bord compte les ventes du mois hors remboursements (US-25)', function () {
    Order::factory()->create(['subtotal' => 10_000, 'shipping_fee' => 200, 'protection_fee' => 570, 'total' => 10_770]);
    Order::factory()->create(['subtotal' => 5_000, 'shipping_fee' => 200, 'protection_fee' => 320, 'total' => 5_520]);
    Order::factory()->refunded()->create(['subtotal' => 9_900, 'shipping_fee' => 200, 'protection_fee' => 565, 'total' => 10_665]);
    Order::factory()->create(['paid_at' => now()->subMonths(2)]);
    Report::factory()->count(3)->create();

    $this->actingAs($this->moderator)->get(route('backoffice.dashboard'))
        ->assertOk()
        ->assertSeeInOrder(['Ventes ce mois-ci', '2', 'Volume vendu', '150,00', 'Frais de protection encaissés', '8,90', 'Signalements ouverts', '3']);
});
