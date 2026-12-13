<?php

/*
 * Signalements (tâche n° 32, US-12, RG-13).
 */

use App\Enums\ListingStatus;
use App\Enums\ReportStatus;
use App\Models\Comment;
use App\Models\Listing;
use App\Models\ModerationLog;
use App\Models\Report;
use App\Models\User;
use App\Notifications\ContentHidden;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();
    $this->listing = Listing::factory()->create();
    $this->user = User::factory()->create();
});

/** Envoie un signalement sur l'annonce, depuis un nouveau compte. */
function reportListing(Listing $listing): void
{
    Volt::actingAs(User::factory()->create())->test('reports.create', ['listing' => $listing])
        ->set('reason', 'Contrefaçon')->call('submit')->assertHasNoErrors()->assertSet('sent', true);
}

test('la page de signalement demande d\'être connecté, pour une annonce comme pour un commentaire', function () {
    $comment = Comment::factory()->for($this->listing)->create(['content' => 'Propos à signaler']);

    $this->get(route('reports.create', $this->listing))->assertRedirect(route('login'));
    $this->actingAs($this->user)->get(route('reports.create', $this->listing))->assertOk()->assertSee('Signaler cette annonce');
    $this->actingAs($this->user)->get(route('reports.comment', $comment))->assertOk()->assertSee('Propos à signaler');
});

test('signaler une annonce, puis un commentaire', function () {
    $comment = Comment::factory()->for($this->listing)->create();

    Volt::actingAs($this->user)->test('reports.create', ['listing' => $this->listing])
        ->set('reason', 'Photos trompeuses')->set('description', 'Photo trouvée sur internet')
        ->call('submit')->assertHasNoErrors()->assertSee('transmis à la modération');
    Volt::actingAs($this->user)->test('reports.create', ['comment' => $comment])
        ->set('reason', 'Propos injurieux ou haineux')->call('submit')->assertHasNoErrors();

    expect($this->listing->reports()->sole())
        ->reporter_id->toBe($this->user->id)->reason->toBe('Photos trompeuses')->status->toBe(ReportStatus::Pending)
        ->and($comment->reports()->count())->toBe(1);
});

test('un même élément n\'est signalé qu\'une fois par utilisateur', function () {
    $first = Volt::actingAs($this->user)->test('reports.create', ['listing' => $this->listing])->set('reason', 'Contrefaçon');
    $second = Volt::actingAs($this->user)->test('reports.create', ['listing' => $this->listing])->set('reason', 'Contrefaçon');
    $first->call('submit')->assertSet('sent', true);
    $second->call('submit')->assertSet('sent', false)->assertSet('alreadyReported', true);

    expect(Report::count())->toBe(1);
    $this->actingAs($this->user)->get(route('reports.create', $this->listing))->assertSee('déjà signalé');
});

test('le motif vient de la liste, et « Autre » demande une précision', function (string $reason, string $field) {
    Volt::actingAs($this->user)->test('reports.create', ['listing' => $this->listing])
        ->set('reason', $reason)->call('submit')->assertHasErrors($field);
    expect(Report::count())->toBe(0);
})->with([['', 'reason'], ['Motif inventé', 'reason'], ['Autre', 'description']]);

test('on ne signale ni son propre contenu, ni un contenu invisible', function () {
    $this->actingAs($this->listing->seller)->get(route('reports.create', $this->listing))->assertForbidden();
    $this->actingAs($this->user)->get(route('reports.create', Listing::factory()->hidden()->create()))->assertNotFound();
    $this->actingAs($this->user)->get(route('reports.comment', Comment::factory()->hidden()->create()))->assertNotFound();
});

test('au-delà de 3 signalements distincts, l\'annonce est masquée en attendant un modérateur', function () {
    foreach (range(1, 3) as $i) {
        reportListing($this->listing);
    }
    expect($this->listing->fresh()->status)->toBe(ListingStatus::Available);

    reportListing($this->listing);

    expect($this->listing->fresh()->status)->toBe(ListingStatus::Hidden)
        ->and($this->listing->reports()->where('status', ReportStatus::Pending)->count())->toBe(4)
        ->and(ModerationLog::sole()->moderator_id)->toBeNull();
    Notification::assertSentToTimes($this->listing->seller, ContentHidden::class, 1);
});

test('les signalements classés ne comptent pas, et une annonce en cours de paiement n\'est pas masquée', function () {
    Report::factory()->for($this->listing)->count(3)->create(['status' => ReportStatus::Dismissed]);
    reportListing($this->listing);

    $reserved = Listing::factory()->reserved()->create();
    Report::factory()->for($reserved)->count(3)->create();
    reportListing($reserved);

    expect($this->listing->fresh()->status)->toBe(ListingStatus::Available)
        ->and($reserved->fresh()->status)->toBe(ListingStatus::Reserved);
});

test('le modérateur confirme ou annule un masquage automatique', function (string $action, ListingStatus $listingStatus, ReportStatus $reportStatus) {
    $listing = Listing::factory()->hidden()->create();
    $reports = Report::factory()->for($listing)->count(4)->create();

    Volt::actingAs(User::factory()->moderator()->create())->test('backoffice.reports-table')
        ->assertSee('Masquée automatiquement')
        ->call($action, $reports->first()->id)->assertHasNoErrors();

    expect($listing->fresh()->status)->toBe($listingStatus)
        ->and($listing->reports()->where('status', $reportStatus)->count())->toBe(4);
})->with([
    ['confirmHiding', ListingStatus::Hidden, ReportStatus::ActionTaken],
    ['restore', ListingStatus::Available, ReportStatus::Dismissed],
]);

test('les signalements sont limités par heure', function () {
    config(['marketplace.reports.per_hour' => 1]);

    Volt::actingAs($this->user)->test('reports.create', ['listing' => $this->listing])
        ->set('reason', 'Contrefaçon')->call('submit')->assertHasNoErrors();
    Volt::actingAs($this->user)->test('reports.create', ['listing' => Listing::factory()->create()])
        ->set('reason', 'Contrefaçon')->call('submit')->assertHasErrors('reason');
});
