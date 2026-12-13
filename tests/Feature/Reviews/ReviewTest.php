<?php

/*
 * Notation des vendeurs (tâche n° 29, US-09, US-19, RG-28, RG-29).
 */

use App\Models\Listing;
use App\Models\Order;
use App\Models\Review;
use App\Models\User;
use App\Notifications\ReviewReceived;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();
    $this->seller = User::factory()->seller()->create(['username' => 'sacha_92']);
    $this->order = Order::factory()->completed()->create();
    $this->listing = Listing::factory()->for($this->seller, 'seller')->sold($this->order)->create();
    $this->buyer = $this->order->buyer;
});

/** Donne un avis au vendeur, sur une nouvelle commande. */
function reviewFor(User $seller, int $rating): Review
{
    $order = Order::factory()->completed()->create();
    Listing::factory()->for($seller, 'seller')->sold($order)->create();

    return Review::factory()->for($order)->create(['rating' => $rating]);
}

test('l\'acheteur note le vendeur d\'une commande terminée, qui est prévenu', function () {
    Volt::actingAs($this->buyer)->test('orders.review', ['order' => $this->order])
        ->assertSee('Notez sacha_92')
        ->set('rating', 4)
        ->set('comment', '  Carte conforme  ')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertSee('Carte conforme');

    expect(Review::sole())
        ->order_id->toBe($this->order->id)
        ->rating->toBe(4)
        ->comment->toBe('Carte conforme');
    Notification::assertSentTo($this->seller, ReviewReceived::class);
});

test('la note est un entier de 1 à 5 et l\'avis fait 500 caractères au plus', function (?int $rating, string $comment, string $field) {
    Volt::actingAs($this->buyer)->test('orders.review', ['order' => $this->order])
        ->set('rating', $rating)
        ->set('comment', $comment)
        ->call('submit')
        ->assertHasErrors($field);

    expect(Review::count())->toBe(0);
})->with([
    'sans note' => [null, '', 'rating'],
    'trop bas' => [0, '', 'rating'],
    'trop haut' => [6, '', 'rating'],
    'avis trop long' => [5, str_repeat('a', 501), 'comment'],
]);

test('plus de notation 14 jours après la fin de la commande', function () {
    $this->travelTo(now()->addDays(13));
    expect($this->buyer->can('create', [Review::class, $this->order]))->toBeTrue();

    $this->travelTo(now()->addDays(2));
    expect($this->buyer->can('create', [Review::class, $this->order]))->toBeFalse();

    Volt::actingAs($this->buyer)->test('orders.review', ['order' => $this->order])
        ->assertDontSee('Votre note')
        ->set('rating', 5)
        ->call('submit')
        ->assertForbidden();
});

test('ni le vendeur ni un tiers ne notent, et jamais deux fois', function () {
    foreach ([$this->seller, User::factory()->create()] as $user) {
        Volt::actingAs($user)->test('orders.review', ['order' => $this->order])
            ->set('rating', 5)->call('submit')->assertForbidden();
    }

    Review::factory()->for($this->order)->create();
    Volt::actingAs($this->buyer)->test('orders.review', ['order' => $this->order])
        ->set('rating', 1)->call('submit')->assertForbidden();

    expect(Review::count())->toBe(1);
});

test('le vendeur répond une seule fois à un avis', function () {
    $review = Review::factory()->for($this->order)->create();

    Volt::actingAs($this->buyer)->test('reviews.card', ['review' => $review])
        ->set('reply', 'Je me réponds')->call('sendReply')->assertForbidden();

    Volt::actingAs($this->seller)->test('reviews.card', ['review' => $review])
        ->set('reply', 'Merci !')->call('sendReply')
        ->assertHasNoErrors()->assertSee('Merci !')
        ->set('reply', 'Encore')->call('sendReply')->assertForbidden();

    expect($review->fresh())->seller_reply->toBe('Merci !')->seller_replied_at->not->toBeNull();
});

test('la note moyenne est arrondie au dixième et ne compte que les avis du vendeur', function () {
    reviewFor($this->seller, 5);
    reviewFor($this->seller, 4);
    reviewFor($this->seller, 4);
    reviewFor(User::factory()->seller()->create(), 1);

    foreach ([User::withRating()->find($this->seller->id), $this->seller->fresh()] as $seller) {
        expect($seller->ratingLabel())->toBe('4,3')->and($seller->ratingCount())->toBe(3);
    }
    expect(User::factory()->create()->ratingLabel())->toBeNull();
});

test('un lot de plusieurs cartes ne compte qu\'un avis', function () {
    Listing::factory()->for($this->seller, 'seller')->sold($this->order)->create();
    Review::factory()->for($this->order)->create(['rating' => 3]);

    expect(User::withRating()->find($this->seller->id)->ratingCount())->toBe(1);
});

test('la note s\'affiche sur la fiche annonce et dans la recherche, sans requête par annonce', function () {
    reviewFor($this->seller, 5);
    reviewFor($this->seller, 4);
    $listing = Listing::factory()->for($this->seller, 'seller')->create();

    $this->get($listing->url())->assertOk()->assertSeeInOrder(['sacha_92', '4,5', '(2 avis)']);

    $queries = function (): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('search'))->assertOk()->assertSee('4,5');

        return count(DB::getQueryLog());
    };
    $before = $queries();
    Listing::factory()->count(5)->create();

    expect($queries())->toBe($before);
});

test('un avis est affiché échappé', function () {
    Review::factory()->for($this->order)->create(['comment' => '<script>alert(1)</script>']);

    $this->actingAs($this->buyer)->get(route('orders.show', $this->order))
        ->assertOk()
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('<script>alert(1)</script>');
});
