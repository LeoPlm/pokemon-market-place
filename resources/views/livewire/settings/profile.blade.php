<?php

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Illuminate\Validation\Rule;
use Livewire\Volt\Component;

new class extends Component {
    public string $username = '';
    public string $email = '';

    /** Identité et adresse : privées, elles préremplissent la livraison au moment d'acheter. */
    public ?string $first_name = null;
    public ?string $last_name = null;
    public ?string $address = null;
    public ?string $postal_code = null;
    public ?string $city = null;
    public ?string $country = null;

    /**
     * Mount the component.
     */
    public function mount(): void
    {
        $this->fill(Auth::user()->only(['username', 'email', 'first_name', 'last_name', 'address', 'postal_code', 'city', 'country']));
    }

    /**
     * Update the profile information for the currently authenticated user.
     */
    public function updateProfileInformation(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            // RG-01 : pseudo unique de 3 à 20 caractères
            'username' => ['required', 'string', 'min:3', 'max:20', 'alpha_dash:ascii', Rule::unique(User::class)->ignore($user->id)],

            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)->ignore($user->id)],
            'first_name' => ['nullable', 'string', 'max:100'],
            'last_name' => ['nullable', 'string', 'max:100'],
            'address' => ['nullable', 'string', 'max:255'],
            'postal_code' => ['nullable', 'string', 'max:10'],
            'city' => ['nullable', 'string', 'max:100'],
            'country' => ['nullable', Rule::in(array_keys(config('marketplace.checkout.shipping_countries')))],
        ]);

        // Un champ vidé redevient nul en base, pas une chaîne vide
        $user->fill(array_map(fn(?string $value) => $value === '' ? null : $value, $validated));

        if ($user->isDirty('email')) {
            $user->email_verified_at = null;
        }

        $user->save();

        $this->dispatch('profile-updated', username: $user->username);
    }

    /**
     * Send an email verification notification to the current user.
     */
    public function resendVerificationNotification(): void
    {
        $user = Auth::user();

        if ($user->hasVerifiedEmail()) {
            $this->redirectIntended(default: route('dashboard', absolute: false));

            return;
        }

        $user->sendEmailVerificationNotification();

        Session::flash('status', 'verification-link-sent');
    }
}; ?>

<section class="w-full">
  @include('partials.settings-heading')

  <x-settings.layout heading="Profil" subheading="Modifiez votre pseudo et votre adresse e-mail">
    <form wire:submit="updateProfileInformation" class="my-6 w-full space-y-6">
      <flux:input wire:model="username" label="Pseudo" type="text" name="username" required autofocus
        autocomplete="username" />

      <div>
        <flux:input wire:model="email" label="Adresse e-mail" type="email" name="email" required
          autocomplete="email" />

        @if (auth()->user() instanceof \Illuminate\Contracts\Auth\MustVerifyEmail && !auth()->user()->hasVerifiedEmail())
          <div>
            <p class="mt-2 text-sm text-gray-800">
              Votre adresse e-mail n'est pas encore vérifiée.

              <button wire:click.prevent="resendVerificationNotification"
                class="focus:outline-hidden rounded-md text-sm text-gray-600 underline hover:text-gray-900 focus:ring-2 focus:ring-indigo-500 focus:ring-offset-2">
                Cliquez ici pour renvoyer l'e-mail de vérification.
              </button>
            </p>

            @if (session('status') === 'verification-link-sent')
              <p class="mt-2 text-sm font-medium text-green-600">
                Un nouveau lien de vérification a été envoyé à votre adresse e-mail.
              </p>
            @endif
          </div>
        @endif
      </div>

      <flux:separator />

      <div>
        <flux:heading>Identité et adresse de livraison</flux:heading>
        <flux:subheading>Facultatif. Jamais affiché sur le site : transmis au vendeur seulement quand vous achetez.
        </flux:subheading>
      </div>
      <div class="grid gap-6 sm:grid-cols-2">
        <flux:input wire:model="first_name" label="Prénom" autocomplete="given-name" />
        <flux:input wire:model="last_name" label="Nom" autocomplete="family-name" />
      </div>
      <flux:input wire:model="address" label="Adresse" autocomplete="street-address" />
      <div class="grid gap-6 sm:grid-cols-2">
        <flux:input wire:model="postal_code" label="Code postal" autocomplete="postal-code" />
        <flux:input wire:model="city" label="Ville" autocomplete="address-level2" />
      </div>
      <flux:select wire:model="country" label="Pays">
        <flux:select.option value="">Non renseigné</flux:select.option>
        @foreach (config('marketplace.checkout.shipping_countries') as $code => $name)
          <flux:select.option :value="$code">{{ $name }}</flux:select.option>
        @endforeach
      </flux:select>

      <div class="flex items-center gap-4">
        <div class="flex items-center justify-end">
          <flux:button variant="primary" type="submit" class="w-full">Enregistrer</flux:button>
        </div>

        <x-action-message class="me-3" on="profile-updated">
          Enregistré.
        </x-action-message>
      </div>
    </form>

    <p class="text-sm">
      <a href="{{ route('users.show', auth()->user()) }}" class="text-brand font-semibold hover:underline"
        wire:navigate>Voir mon profil public →</a>
    </p>

    <livewire:settings.delete-user-form />
  </x-settings.layout>
</section>
