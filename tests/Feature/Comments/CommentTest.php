<?php

/*
 * Commentaires publics sous une annonce (tâche n° 30, US-11, US-19, RG-30).
 */

use App\Models\Comment;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;
use App\Notifications\CommentPosted;
use App\Notifications\ContentHidden;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();
    $this->listing = Listing::factory()->create();
    $this->seller = $this->listing->seller;
    $this->user = User::factory()->create();
});

test('un visiteur lit les commentaires mais doit se connecter pour écrire', function () {
    Comment::factory()->for($this->listing)->create(['content' => 'Le centrage est-il bon ?']);

    $this->get($this->listing->url())->assertOk()
        ->assertSee('Questions et commentaires (1)')
        ->assertSee('Le centrage est-il bon ?')
        ->assertSee('pour poser une question.');

    Volt::test('listings.comments', ['listing' => $this->listing])
        ->set('content', 'Bonjour')->call('post')->assertForbidden();
});

test('poser une question prévient le vendeur', function () {
    Volt::actingAs($this->user)->test('listings.comments', ['listing' => $this->listing])
        ->set('content', ' Encore disponible ? ')->call('post')
        ->assertHasNoErrors()->assertSet('content', '')->assertSee('Encore disponible ?');

    expect(Comment::sole())->content->toBe('Encore disponible ?')->user_id->toBe($this->user->id)->parent_id->toBeNull();
    Notification::assertSentTo($this->seller, CommentPosted::class);
});

test('le vendeur répond avec le badge « Vendeur », l\'auteur de la question est prévenu', function () {
    $question = Comment::factory()->for($this->listing)->for($this->user)->create();

    Volt::actingAs($this->seller)->test('listings.comments', ['listing' => $this->listing])
        ->assertDontSee('>Vendeur<', false)
        ->call('startReply', $question->id)
        ->set('reply', 'Oui, très bon centrage')->call('postReply')
        ->assertHasNoErrors()->assertSee('Oui, très bon centrage')->assertSee('Vendeur');

    expect($question->replies()->count())->toBe(1);
    Notification::assertSentTo($this->user, CommentPosted::class);
    Notification::assertNotSentTo($this->seller, CommentPosted::class);
});

test('on ne répond pas à un commentaire d\'une autre annonce', function () {
    $other = Comment::factory()->create();

    Volt::actingAs($this->user)->test('listings.comments', ['listing' => $this->listing])
        ->call('startReply', $other->id)->set('reply', 'Coucou')->call('postReply')->assertNotFound();
});

test('commentaire vide ou de plus de 500 caractères refusé', function (string $content) {
    Volt::actingAs($this->user)->test('listings.comments', ['listing' => $this->listing])
        ->set('content', $content)->call('post')->assertHasErrors('content');
    expect(Comment::count())->toBe(0);
})->with(['   ', str_repeat('a', 501)]);

test('un compte suspendu ou non vérifié ne commente pas', function () {
    foreach ([User::factory()->suspended()->create(), User::factory()->unverified()->create()] as $user) {
        Volt::actingAs($user)->test('listings.comments', ['listing' => $this->listing])
            ->set('content', 'Bonjour')->call('post')->assertForbidden();
    }
});

test('les commentaires sont fermés sur une annonce vendue', function () {
    $sold = Listing::factory()->sold()->create();

    Volt::actingAs($this->user)->test('listings.comments', ['listing' => $sold])
        ->assertSee('Les commentaires sont fermés')
        ->set('content', 'Trop tard ?')->call('post')->assertForbidden();
});

test('les commentaires sont limités par minute (anti-spam)', function () {
    config(['marketplace.comments.per_minute' => 2]);
    $component = Volt::actingAs($this->user)->test('listings.comments', ['listing' => $this->listing]);

    foreach (['un', 'deux'] as $content) {
        $component->set('content', $content)->call('post')->assertHasNoErrors();
    }
    $component->set('content', 'trois')->call('post')->assertHasErrors('content');

    expect(Comment::count())->toBe(2);
});

test('l\'auteur supprime son commentaire, pas celui des autres (RG-30)', function () {
    $comment = Comment::factory()->for($this->listing)->for($this->user)->create();

    Volt::actingAs($this->seller)->test('listings.comments', ['listing' => $this->listing])
        ->call('delete', $comment->id)->assertForbidden();
    Volt::actingAs($this->user)->test('listings.comments', ['listing' => $this->listing])
        ->call('delete', $comment->id)->assertOk();

    expect(Comment::count())->toBe(0);
});

test('un commentaire signalé, ou dont une réponse est signalée, ne peut plus être supprimé', function () {
    $question = Comment::factory()->for($this->listing)->for($this->user)->create();
    $reply = Comment::factory()->replyTo($question)->create();
    Report::factory()->forComment($reply)->create();

    expect($this->user->can('delete', $question))->toBeFalse()
        ->and($reply->user->can('delete', $reply))->toBeFalse();
});

test('la modération masque un commentaire avec un motif : il disparaît et l\'auteur est prévenu', function () {
    $comment = Comment::factory()->for($this->listing)->for($this->user)->create(['content' => 'Message injurieux']);

    Volt::actingAs($this->seller)->test('moderation.hide', ['content' => $comment])
        ->set('reason', 'Propos injurieux')->call('hide')->assertForbidden();
    Volt::actingAs(User::factory()->moderator()->create())->test('moderation.hide', ['content' => $comment])
        ->set('reason', 'Propos injurieux')->call('hide')->assertHasNoErrors()->assertDispatched('content-hidden');

    $this->get($this->listing->url())->assertDontSee('Message injurieux');
    Notification::assertSentTo($this->user, ContentHidden::class);
});

test('un commentaire est affiché échappé (XSS)', function () {
    Comment::factory()->for($this->listing)->create(['content' => '<img src=x onerror=alert(1)>']);

    $this->get($this->listing->url())->assertDontSee('<img src=x onerror=alert(1)>', false);
});
