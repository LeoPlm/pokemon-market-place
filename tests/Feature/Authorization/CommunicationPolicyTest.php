<?php

/*
 * Commentaires, messagerie privée (RG-31) et signalements (RG-13).
 */

use App\Models\Comment;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Report;
use App\Models\User;

test('commenter demande un compte actif ; l\'équipe peut commenter', function () {
    expect(User::factory()->create()->can('create', Comment::class))->toBeTrue()
        ->and(User::factory()->moderator()->create()->can('create', Comment::class))->toBeTrue()
        ->and(User::factory()->suspended()->create()->can('create', Comment::class))->toBeFalse()
        ->and(User::factory()->unverified()->create()->can('create', Comment::class))->toBeFalse();
});

test('seul l\'auteur modifie son commentaire, s\'il n\'est pas masqué', function () {
    $comment = Comment::factory()->create();

    expect($comment->user->can('update', $comment))->toBeTrue()
        ->and(User::factory()->create()->can('update', $comment))->toBeFalse()
        ->and($comment->user->can('update', Comment::factory()->for($comment->user)->hidden()->create()))->toBeFalse();
});

test('masquer un commentaire est réservé à l\'équipe', function () {
    $comment = Comment::factory()->create();

    expect(User::factory()->moderator()->create()->can('hide', $comment))->toBeTrue()
        ->and($comment->user->can('hide', $comment))->toBeFalse();
});

test('seuls les deux participants lisent une conversation', function () {
    $conversation = Conversation::factory()->create();

    expect($conversation->buyer->can('view', $conversation))->toBeTrue()
        ->and($conversation->listing->seller->can('view', $conversation))->toBeTrue()
        ->and(User::factory()->create()->can('view', $conversation))->toBeFalse()
        ->and(User::factory()->admin()->create()->can('view', $conversation))->toBeFalse();
});

test('contacter un vendeur : pas sur sa propre annonce, pas depuis l\'équipe', function () {
    $listing = Listing::factory()->create();

    expect(User::factory()->create()->can('create', [Conversation::class, $listing]))->toBeTrue()
        ->and($listing->seller->can('create', [Conversation::class, $listing]))->toBeFalse()
        ->and(User::factory()->moderator()->create()->can('create', [Conversation::class, $listing]))->toBeFalse();
});

test('un participant suspendu lit encore la conversation mais n\'écrit plus', function () {
    $buyer = User::factory()->suspended()->create();
    $conversation = Conversation::factory()->for($buyer, 'buyer')->create();

    expect($buyer->can('view', $conversation))->toBeTrue()
        ->and($buyer->can('sendMessage', $conversation))->toBeFalse()
        ->and($conversation->listing->seller->can('sendMessage', $conversation))->toBeTrue();
});

test('signaler : pas son propre contenu, pas depuis l\'équipe ni suspendu', function () {
    $listing = Listing::factory()->create();
    $comment = Comment::factory()->create();

    expect(User::factory()->create()->can('create', [Report::class, $listing]))->toBeTrue()
        ->and(User::factory()->create()->can('create', [Report::class, $comment]))->toBeTrue()
        ->and($listing->seller->can('create', [Report::class, $listing]))->toBeFalse()
        ->and($comment->user->can('create', [Report::class, $comment]))->toBeFalse()
        ->and(User::factory()->moderator()->create()->can('create', [Report::class, $listing]))->toBeFalse()
        ->and(User::factory()->suspended()->create()->can('create', [Report::class, $listing]))->toBeFalse();
});

test('traiter un signalement en attente est réservé à l\'équipe', function () {
    $report = Report::factory()->create();

    expect(User::factory()->moderator()->create()->can('handle', $report))->toBeTrue()
        ->and($report->reporter->can('handle', $report))->toBeFalse();
});
