<?php

/*
 * Rôles, back-office et suspension (section 4 d'AGENT.md).
 * Hiérarchie : un modérateur suspend des utilisateurs, un admin suspend aussi des modérateurs,
 * personne ne suspend un admin ni ne se vise soi-même.
 */

use App\Models\User;
use Illuminate\Support\Facades\Gate;

test('un nouvel utilisateur a le rôle « user » avant même d\'être enregistré', function () {
    expect((new User)->isStaff())->toBeFalse()
        ->and((new User)->role->value)->toBe('user');
});

test('le back-office est réservé à l\'équipe non suspendue', function (string $state, bool $allowed) {
    $user = User::factory()->{$state}()->create();

    expect(Gate::forUser($user)->allows('access-backoffice'))->toBe($allowed);
})->with([
    'utilisateur' => ['seller', false],
    'modérateur' => ['moderator', true],
    'admin' => ['admin', true],
]);

test('un modérateur suspendu perd l\'accès au back-office', function () {
    $moderator = User::factory()->moderator()->suspended()->create();

    expect(Gate::forUser($moderator)->allows('access-backoffice'))->toBeFalse();
});

test('un visiteur n\'accède pas au back-office', function () {
    expect(Gate::allows('access-backoffice'))->toBeFalse();
});

test('qui peut suspendre qui', function (string $actorRole, string $targetRole, bool $allowed) {
    $actor = User::factory()->{$actorRole}()->create();
    $target = User::factory()->{$targetRole}()->create();

    expect($actor->can('suspend', $target))->toBe($allowed);
})->with([
    'modérateur → utilisateur' => ['moderator', 'seller', true],
    'modérateur → modérateur' => ['moderator', 'moderator', false],
    'modérateur → admin' => ['moderator', 'admin', false],
    'admin → utilisateur' => ['admin', 'seller', true],
    'admin → modérateur' => ['admin', 'moderator', true],
    'admin → admin' => ['admin', 'admin', false],
    'utilisateur → utilisateur' => ['seller', 'seller', false],
]);

test('personne ne se suspend soi-même', function () {
    $admin = User::factory()->admin()->create();

    expect($admin->can('suspend', $admin))->toBeFalse();
});

test('un modérateur suspendu ne peut plus suspendre', function () {
    $moderator = User::factory()->moderator()->suspended()->create();

    expect($moderator->can('suspend', User::factory()->create()))->toBeFalse();
});

test('suspendre puis lever la suspension', function () {
    $moderator = User::factory()->moderator()->create();
    $user = User::factory()->create();

    expect($moderator->can('unsuspend', $user))->toBeFalse(); // pas encore suspendu

    $user->suspend();

    expect($user->fresh()->isSuspended())->toBeTrue()
        ->and($user->fresh()->isActive())->toBeFalse()
        ->and($moderator->can('suspend', $user))->toBeFalse() // déjà suspendu
        ->and($moderator->can('unsuspend', $user))->toBeTrue();

    $user->unsuspend();

    expect($user->fresh()->isSuspended())->toBeFalse();
});

test('seul un admin change un rôle, et jamais celui d\'un autre admin', function () {
    $admin = User::factory()->admin()->create();
    $moderator = User::factory()->moderator()->create();
    $user = User::factory()->create();

    expect($admin->can('changeRole', $user))->toBeTrue()
        ->and($admin->can('changeRole', $moderator))->toBeTrue()
        ->and($admin->can('changeRole', User::factory()->admin()->create()))->toBeFalse()
        ->and($moderator->can('changeRole', $user))->toBeFalse();
});

test('le rôle et la suspension ne peuvent pas être remplis depuis un formulaire', function () {
    $user = User::factory()->create();

    $user->fill(['role' => 'admin', 'suspended_at' => now()])->save();

    expect($user->fresh()->isAdmin())->toBeFalse()
        ->and($user->fresh()->isSuspended())->toBeFalse();
});
