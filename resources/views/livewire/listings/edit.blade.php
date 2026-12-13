<?php

use App\Actions\Listings\UpdateListing;
use App\Livewire\Forms\ListingForm;
use App\Models\Listing;
use App\Models\ListingPhoto;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * Modifier une annonce disponible (RG-10) : tout sauf la carte de référence.
 * Mêmes règles que la création (ListingForm), enregistrement par l'action UpdateListing.
 */
new class extends Component {
    use WithFileUploads;

    /** #[Locked] : le navigateur ne peut pas remplacer l'annonce par une autre en cours de route. */
    #[Locked]
    public Listing $listing;

    public ListingForm $form;

    /**
     * Photos déjà enregistrées que le vendeur a choisi de supprimer (appliqué seulement à l'enregistrement).
     * #[Locked] : seule la méthode toggleExistingPhoto(int) la modifie, jamais une valeur envoyée par le navigateur.
     *
     * @var list<int>
     */
    #[Locked]
    public array $removedPhotoIds = [];

    public function mount(Listing $listing): void
    {
        // Son annonce, encore disponible, et un compte actif (ListingPolicy::update)
        $this->authorize('update', $listing);

        $this->listing = $listing;
        $this->form->fillFromListing($listing);
    }

    /**
     * @return Collection<int, ListingPhoto>
     */
    #[Computed]
    public function keptPhotos(): Collection
    {
        return $this->listing->photos->reject(fn(ListingPhoto $photo) => in_array($photo->id, $this->removedPhotoIds, true))->values();
    }

    public function toggleExistingPhoto(int $photoId): void
    {
        $this->removedPhotoIds = in_array($photoId, $this->removedPhotoIds, true) ? array_values(array_diff($this->removedPhotoIds, [$photoId])) : [...$this->removedPhotoIds, $photoId];

        $this->resetErrorBag('form.photos');
    }

    public function removeNewPhoto(int $index): void
    {
        $photos = $this->form->photos;
        unset($photos[$index]);
        $this->form->photos = array_values($photos);
    }

    public function updated(string $property): void
    {
        $this->resetErrorBag($property);

        if ($property === 'form.is_graded') {
            $this->form->clearHiddenGradingFields();
        }
    }

    public function save(): void
    {
        // Revérifié à l'envoi (l'annonce a pu être réservée entre-temps), puis une dernière fois
        // dans l'action, sous verrou de la ligne en base
        $this->authorize('update', $this->listing->refresh());

        $rules = $this->form->rulesForUpdate($this->keptPhotos->count());
        $data = array_map(fn($value) => $value === '' ? null : $value, $this->form->validate($rules));

        app(UpdateListing::class)->handle(auth()->user(), $this->listing, $data, $this->form->photos, $this->removedPhotoIds);

        session()->flash('status', 'Votre annonce est modifiée.');

        $this->redirect(route('listings.mine', absolute: false), navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-2xl space-y-6">
  <div>
    <flux:heading size="xl" level="1">Modifier l'annonce</flux:heading>
    <flux:subheading>Tout se modifie sauf la carte : pour vendre une autre carte, créez une nouvelle annonce.
    </flux:subheading>
  </div>

  {{-- La carte de référence, non modifiable --}}
  <div class="flex items-center gap-4 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
    @if ($listing->card->image)
      <img src="{{ $listing->card->imageUrl('low') }}" alt="" class="w-20 rounded-md shadow">
    @endif
    <div>
      <p class="text-lg font-medium">{{ $listing->card->displayName() }}</p>
      <p class="text-sm text-zinc-500">{{ $listing->card->set->displayName() }} · n° {{ $listing->card->number }}</p>
    </div>
  </div>

  <form wire:submit="save" class="space-y-6">
    @include('partials.listings.copy-fields')

    {{-- Photos (RG-08) : celles déjà en ligne, puis les nouvelles --}}
    <div class="space-y-3">
      <flux:label>Photos (2 à 8 au total : la première est le recto, la deuxième le verso)</flux:label>

      <div class="grid grid-cols-4 gap-3">
        @foreach ($listing->photos as $photo)
          @php($removed = in_array($photo->id, $removedPhotoIds, true))
          <div wire:key="existing-photo-{{ $photo->id }}" class="relative">
            <img src="{{ $photo->thumbnailUrl() }}" alt="Photo {{ $loop->iteration }}" @class([
                'aspect-[5/7] w-full rounded object-cover',
                'opacity-30 grayscale' => $removed,
            ])>
            <button type="button" wire:click="toggleExistingPhoto({{ $photo->id }})"
              class="absolute right-1 top-1 rounded bg-black/60 px-1 text-xs text-white">
              {{ $removed ? 'Garder' : 'Supprimer' }}
            </button>
          </div>
        @endforeach

        @foreach ($form->photos as $index => $photo)
          <div wire:key="new-photo-{{ $index }}" class="relative">
            @if ($photo->isPreviewable())
              <img src="{{ $photo->temporaryUrl() }}" alt="Nouvelle photo {{ $index + 1 }}"
                class="aspect-[5/7] w-full rounded object-cover ring-2 ring-green-500">
            @endif
            <span class="absolute left-1 top-1 rounded bg-green-600 px-1 text-xs text-white">Nouvelle</span>
            <button type="button" wire:click="removeNewPhoto({{ $index }})"
              class="absolute right-1 top-1 rounded bg-black/60 px-1 text-xs text-white">Retirer</button>
          </div>
        @endforeach
      </div>

      <input type="file" wire:model="form.photos" multiple accept="image/jpeg,image/png,image/webp"
        class="block w-full text-sm">
      <p class="text-sm text-zinc-500">
        {{ $this->keptPhotos->count() + count($form->photos) }} photo(s) après enregistrement.
        Les nouvelles photos s'ajoutent après celles gardées. JPEG, PNG ou WebP, 5 Mo maximum.
      </p>
      <div wire:loading wire:target="form.photos" class="text-sm text-zinc-500">Envoi en cours…</div>

      <flux:error name="form.photos" />
      @foreach ($errors->get('form.photos.*') as $messages)
        @foreach ($messages as $message)
          <p class="text-sm text-red-600">{{ $message }}</p>
        @endforeach
      @endforeach
    </div>

    @include('partials.listings.sale-fields')

    <div class="flex justify-between">
      <flux:button :href="route('listings.mine')" wire:navigate>Annuler</flux:button>
      <flux:button type="submit" variant="primary">Enregistrer les modifications</flux:button>
    </div>
  </form>
</section>
