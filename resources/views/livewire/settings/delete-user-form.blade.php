<?php

use App\Actions\Users\DeleteAccount;
use App\Livewire\Actions\Logout;
use Illuminate\Support\Facades\Auth;
use Livewire\Volt\Component;

new class extends Component {
    public string $password = '';

    /**
     * Supprime (anonymise) le compte connecté, après confirmation du mot de passe (RG-03).
     */
    public function deleteUser(DeleteAccount $delete, Logout $logout): void
    {
        $this->validate([
            'password' => ['required', 'string', 'current_password'],
        ]);

        $user = Auth::user();
        $delete->handle($user);
        $logout();

        $this->redirect('/', navigate: true);
    }
}; ?>

<section class="mt-10 space-y-6">
  <div class="relative mb-5">
    <flux:heading>Supprimer le compte</flux:heading>
    <flux:subheading>Vos données personnelles sont effacées. L'historique des commandes est conservé, sans votre nom.
    </flux:subheading>
  </div>

  <flux:modal.trigger name="confirm-user-deletion">
    <flux:button variant="danger" x-data=""
      x-on:click.prevent="$dispatch('open-modal', 'confirm-user-deletion')">
      Supprimer le compte
    </flux:button>
  </flux:modal.trigger>

  <flux:modal name="confirm-user-deletion" :show="$errors->isNotEmpty()" focusable class="max-w-lg">
    <form wire:submit="deleteUser" class="space-y-6">
      <div>
        <flux:heading size="lg">Voulez-vous vraiment supprimer votre compte ?</flux:heading>

        <flux:subheading>
          Cette action est définitive. Saisissez votre mot de passe pour confirmer la suppression de votre compte.
        </flux:subheading>
      </div>

      <flux:input wire:model="password" id="password" label="Mot de passe" type="password" name="password" />

      <div class="flex justify-end space-x-2">
        <flux:modal.close>
          <flux:button variant="filled">Annuler</flux:button>
        </flux:modal.close>

        <flux:button variant="danger" type="submit">Supprimer le compte</flux:button>
      </div>
    </form>
  </flux:modal>
</section>
