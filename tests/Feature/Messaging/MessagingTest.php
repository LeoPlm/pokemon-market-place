<?php

/*
 * Messagerie privée acheteur-vendeur (tâche n° 28, RG-31).
 */

use App\Enums\ListingStatus;
use App\Models\Conversation;
use App\Models\Listing;
use App\Models\Message;
use App\Models\Order;
use App\Models\User;
use App\Notifications\NewMessage;
use Illuminate\Support\Facades\Notification;
use Livewire\Volt\Volt;

beforeEach(function () {
    Notification::fake();

    $this->seller = User::factory()->seller()->create();
    $this->buyer = User::factory()->create();
    $this->listing = Listing::factory()->for($this->seller, 'seller')->create();
});

test('« Contacter le vendeur » n\'écrit rien en base : la conversation naît au premier message', function () {
    $this->actingAs($this->buyer)->get(route('conversations.start', $this->listing))->assertOk();
    expect(Conversation::count())->toBe(0);

    Volt::actingAs($this->buyer)->test('messages.index', ['listing' => $this->listing])
        ->set('content', 'Bonjour, le centrage est-il bon ?')
        ->call('send')
        ->assertHasNoErrors();

    $conversation = Conversation::sole();
    expect($conversation)
        ->buyer_id->toBe($this->buyer->id)
        ->listing_id->toBe($this->listing->id)
        ->and($conversation->messages()->sole())
        ->sender_id->toBe($this->buyer->id)
        ->content->toBe('Bonjour, le centrage est-il bon ?');
});

test('une seule conversation par couple annonce / acheteur (RG-31) : elle est rouverte', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();

    $this->actingAs($this->buyer)->get(route('conversations.start', $this->listing))
        ->assertRedirect(route('messages.index', $conversation));
});

test('pas de conversation avec soi-même, ni pour l\'équipe', function () {
    $this->actingAs($this->seller)->get(route('conversations.start', $this->listing))->assertForbidden();
    $this->actingAs(User::factory()->moderator()->create())->get(route('conversations.start', $this->listing))->assertForbidden();
});

test('l\'acheteur peut écrire au vendeur après l\'achat, pas un tiers sur une annonce vendue', function () {
    $order = Order::factory()->for($this->buyer, 'buyer')->create();
    $this->listing->forceFill(['status' => ListingStatus::Sold, 'order_id' => $order->id])->save();

    expect($this->buyer->can('create', [Conversation::class, $this->listing->fresh()]))->toBeTrue()
        ->and(User::factory()->create()->can('create', [Conversation::class, $this->listing->fresh()]))->toBeFalse();
});

test('un tiers ne peut ni lire ni écrire dans une conversation', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    Message::factory()->for($conversation)->create(['content' => 'Message privé']);
    $stranger = User::factory()->create();

    $this->actingAs($stranger)->get(route('messages.index', $conversation))->assertForbidden();
    expect($stranger->can('sendMessage', $conversation))->toBeFalse();
});

test('le vendeur répond ; le destinataire voit ses messages et ils passent « lus »', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    $question = Message::factory()->for($conversation)->create();

    expect(Message::unreadFor($this->seller)->count())->toBe(1);

    Volt::actingAs($this->seller)->test('messages.index', ['conversation' => $conversation])
        ->assertSee($question->content)
        ->set('content', 'Oui, très bon centrage.')
        ->call('send')
        ->assertHasNoErrors();

    expect($question->fresh()->read_at)->not->toBeNull()
        ->and(Message::unreadFor($this->seller)->count())->toBe(0)
        ->and(Message::unreadFor($this->buyer)->count())->toBe(1);
    Notification::assertSentTo($this->buyer, NewMessage::class);
});

test('le message est échappé à l\'affichage (XSS)', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    Message::factory()->for($conversation)->create(['content' => '<script>alert(1)</script>']);

    $this->actingAs($this->seller)->get(route('messages.index', $conversation))
        ->assertDontSee('<script>alert(1)</script>', false)
        ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
});

test('un message vide ou de plus de 2 000 caractères est refusé (RG-31)', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();

    Volt::actingAs($this->buyer)->test('messages.index', ['conversation' => $conversation])
        ->set('content', '')->call('send')->assertHasErrors('content')
        ->set('content', str_repeat('a', 2001))->call('send')->assertHasErrors('content');

    expect(Message::count())->toBe(0);
});

test('un utilisateur suspendu ne peut plus écrire', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    $this->buyer->suspend();

    Volt::actingAs($this->buyer)->test('messages.index', ['conversation' => $conversation])
        ->set('content', 'Bonjour')
        ->call('send')
        ->assertForbidden();
});

test('anti-spam : au-delà de 10 messages par minute, l\'envoi est refusé', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    $component = Volt::actingAs($this->buyer)->test('messages.index', ['conversation' => $conversation]);

    foreach (range(1, 10) as $i) {
        $component->set('content', "Message {$i}")->call('send')->assertHasNoErrors();
    }
    $component->set('content', 'Un de trop')->call('send')->assertHasErrors('content');

    expect(Message::count())->toBe(10);
});

test('l\'email de nouveau message n\'est pas envoyé si le message a été lu entre-temps', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    $message = Message::factory()->for($conversation)->create();

    expect((new NewMessage($message))->shouldSend($this->seller, 'mail'))->toBeTrue();
    $message->forceFill(['read_at' => now()])->save();
    expect((new NewMessage($message))->shouldSend($this->seller, 'mail'))->toBeFalse();
});

test('la liste ne montre au vendeur que les conversations qui ont un message', function () {
    $empty = Conversation::factory()->for($this->listing)->create();
    $active = Conversation::factory()->for($this->listing)->create();
    Message::factory()->for($active)->create(['content' => 'Toujours disponible ?']);

    Volt::actingAs($this->seller)->test('messages.index')
        ->assertSee('Toujours disponible ?')
        ->assertDontSee(route('messages.index', $empty));
});

test('le badge du header compte les messages non lus', function () {
    $conversation = Conversation::factory()->for($this->listing)->for($this->buyer, 'buyer')->create();
    Message::factory()->for($conversation)->count(2)->create();

    Volt::actingAs($this->seller)->test('messages.unread-badge')->assertSee('Messages (2)');
});
