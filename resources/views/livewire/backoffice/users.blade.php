<?php

use App\Actions\Moderation\ManageUser;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Back-office : utilisateurs. Recherche par pseudo ou email, suspension et réactivation (US-23), changement
 * de rôle (US-24, administrateur uniquement). Les droits suivent la hiérarchie des rôles (UserPolicy).
 */
new #[Layout('components.layouts.backoffice')] class extends Component {
    use WithPagination;

    #[Url(as: 'q')]
    public string $search = '';

    public ?int $suspendingId = null;

    public string $reason = '';

    public ?string $notice = null;

    public function rendering(View $view): void
    {
        $view->title('Utilisateurs');
    }

    public function updatedSearch(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginator<int, User>
     */
    #[Computed]
    public function users(): LengthAwarePaginator
    {
        $term = trim($this->search);

        return User::query()
            // Saisie passée en paramètre lié (binding) : pas d'injection SQL possible
            ->when($term !== '', fn($q) => $q->where(fn($q) => $q->where('username', 'like', '%' . $term . '%')->orWhere('email', 'like', '%' . $term . '%')))
            ->orderBy('username')
            ->paginate(20);
    }

    public function startSuspending(int $userId): void
    {
        [$this->suspendingId, $this->reason] = [$userId, ''];
        $this->resetValidation();
    }

    public function suspend(ManageUser $manage): void
    {
        $target = User::findOrFail($this->suspendingId);
        $this->authorize('suspend', $target);
        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motif']);

        $manage->suspend(auth()->user(), $target, trim($this->reason));
        $this->done("{$target->username} est suspendu.");
    }

    public function unsuspend(int $userId, ManageUser $manage): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('unsuspend', $target);

        $manage->unsuspend(auth()->user(), $target);
        $this->done("La suspension de {$target->username} est levée.");
    }

    public function changeRole(int $userId, string $role, ManageUser $manage): void
    {
        $target = User::findOrFail($userId);
        $this->authorize('changeRole', $target);
        // Liste blanche : l'administrateur ne se crée pas depuis le back-office
        validator(['role' => $role], ['role' => [Rule::in([UserRole::User->value, UserRole::Moderator->value])]])->validate();

        $manage->changeRole(auth()->user(), $target, UserRole::from($role));
        $this->done("{$target->username} est maintenant " . mb_strtolower(UserRole::from($role)->label()) . '.');
    }

    private function done(string $notice): void
    {
        $this->notice = $notice;
        $this->reset('suspendingId', 'reason');
        unset($this->users);
    }
}; ?>

<div class="space-y-6">
  <h1 class="font-display text-[32px] font-bold">Utilisateurs</h1>

  <flux:input wire:model.live.debounce.400ms="search" icon="magnifying-glass" placeholder="Pseudo ou email"
    aria-label="Rechercher un utilisateur" class="max-w-md" />

  @if ($notice)
    <flux:callout variant="success" icon="check-circle" :heading="$notice" />
  @endif

  <div class="overflow-x-auto rounded-lg border border-zinc-200">
    <table class="w-full text-left text-sm">
      <thead class="bg-brand-soft text-xs font-semibold text-zinc-900">
        <tr>
          <th scope="col" class="px-4 py-3">Pseudo</th>
          <th scope="col" class="px-4 py-3">Email</th>
          <th scope="col" class="px-4 py-3">Rôle</th>
          <th scope="col" class="px-4 py-3">Statut</th>
          <th scope="col" class="px-4 py-3">Actions</th>
        </tr>
      </thead>
      <tbody class="divide-y divide-zinc-100">
        @foreach ($this->users as $user)
          <tr wire:key="user-{{ $user->id }}">
            <td class="px-4 py-3 font-semibold">{{ $user->username }}</td>
            <td class="px-4 py-3">{{ $user->email }}</td>
            <td class="px-4 py-3">
              @can('changeRole', $user)
                <select aria-label="Rôle de {{ $user->username }}"
                  wire:change="changeRole({{ $user->id }}, $event.target.value)"
                  class="rounded-md border border-zinc-300 px-2 py-1 text-sm">
                  @foreach ([App\Enums\UserRole::User, App\Enums\UserRole::Moderator] as $role)
                    <option value="{{ $role->value }}" @selected($user->role === $role)>{{ $role->label() }}</option>
                  @endforeach
                </select>
              @else
                {{ $user->role->label() }}
              @endcan
            </td>
            <td class="px-4 py-3">
              @if ($user->isSuspended())
                <flux:badge color="red" size="sm">Suspendu</flux:badge>
              @else
                <flux:badge color="green" size="sm">Actif</flux:badge>
              @endif
            </td>
            <td class="px-4 py-3">
              @can('suspend', $user)
                <flux:button size="xs" wire:click="startSuspending({{ $user->id }})">Suspendre</flux:button>
              @endcan
              @can('unsuspend', $user)
                <flux:button size="xs" wire:click="unsuspend({{ $user->id }})">Réactiver</flux:button>
              @endcan
            </td>
          </tr>
          @if ($suspendingId === $user->id)
            <tr wire:key="suspend-{{ $user->id }}">
              <td colspan="5" class="bg-zinc-50 px-4 py-4">
                <form wire:submit="suspend" class="flex flex-col gap-3 sm:flex-row sm:items-start">
                  <div class="flex-1">
                    <flux:input wire:model="reason" label="Motif de la suspension" required />
                  </div>
                  <div class="flex gap-2 sm:pt-6">
                    <flux:button type="submit" variant="danger">Suspendre</flux:button>
                    <flux:button wire:click="$set('suspendingId', null)">Annuler</flux:button>
                  </div>
                </form>
              </td>
            </tr>
          @endif
        @endforeach
      </tbody>
    </table>
  </div>

  {{ $this->users->links() }}
</div>
