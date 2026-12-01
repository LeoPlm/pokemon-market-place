<?php

use App\Actions\Listings\CreateListing;
use App\Enums\CardCondition;
use App\Enums\Edition;
use App\Enums\GradingCompany;
use App\Enums\Language;
use App\Enums\ShippingMethod;
use App\Livewire\Forms\ListingForm;
use App\Models\Card;
use App\Models\Listing;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Volt\Component;
use Livewire\WithFileUploads;

/*
 * Création d'une annonce en 4 étapes (US vendeur) : carte du catalogue, détails, photos, prix.
 * Les règles sont dans ListingForm, l'enregistrement dans l'action CreateListing.
 */
new class extends Component {
    use WithFileUploads;

    public ListingForm $form;

    public int $step = 1;

    /** Texte tapé dans la recherche de carte (autocomplétion). */
    public string $cardSearch = '';

    /** Champs vérifiés avant de passer à l'étape suivante. */
    private const STEP_FIELDS = [
        1 => ['card_id'],
        2 => ['is_graded', 'card_condition', 'grading_company', 'grade', 'edition', 'language'],
        3 => ['photos', 'photos.*'],
        4 => ['price', 'shipping_method', 'description'],
    ];

    public function mount(): void
    {
        // RG-02 : compte actif hors équipe, avec un compte vendeur Stripe activé (ListingPolicy::create)
        $this->authorize('create', Listing::class);
    }

    /**
     * Cartes du catalogue correspondant à la recherche : chaque mot doit se retrouver dans le nom
     * de la carte ou de son extension, en français ou en anglais (« dracaufeu set de base », « charizard base »).
     *
     * @return Collection<int, Card>
     */
    #[Computed]
    public function cards(): Collection
    {
        $words = preg_split('/\s+/', trim($this->cardSearch), -1, PREG_SPLIT_NO_EMPTY);

        if ($words === [] || mb_strlen(trim($this->cardSearch)) < 2) {
            return collect();
        }

        $query = Card::query()->with('set');

        foreach ($words as $word) {
            // % et _ sont des jokers en SQL : on les échappe pour chercher le caractère lui-même
            $like = '%' . addcslashes($word, '%_\\') . '%';

            $query->where(fn(Builder $q) => $q->where('name', 'like', $like)->orWhere('name_fr', 'like', $like)->orWhereHas('set', fn(Builder $set) => $set->where('name', 'like', $like)->orWhere('name_fr', 'like', $like)));
        }

        return $query->orderByRaw('coalesce(name_fr, name)')->limit(10)->get();
    }

    #[Computed]
    public function selectedCard(): ?Card
    {
        return $this->form->card_id ? Card::with('set')->find($this->form->card_id) : null;
    }

    public function selectCard(int $cardId): void
    {
        $this->form->card_id = $cardId;
        $this->cardSearch = '';
    }

    public function removePhoto(int $index): void
    {
        $photos = $this->form->photos;
        unset($photos[$index]);
        $this->form->photos = array_values($photos);
    }

    public function next(): void
    {
        $this->form->validateFields(self::STEP_FIELDS[$this->step]);
        $this->step = min($this->step + 1, 4);
    }

    public function previous(): void
    {
        $this->step = max($this->step - 1, 1);
    }

    /**
     * Appelé par Livewire à chaque champ modifié (wire:model.live ou .blur).
     */
    public function updated(string $property): void
    {
        // Le message d'erreur d'un champ disparaît dès que l'utilisateur le corrige
        $this->resetErrorBag($property);

        // RG-07 : en cochant ou décochant « gradée », on vide les champs qui deviennent cachés,
        // sinon une valeur invisible bloquerait l'envoi (un état ET une note)
        if ($property === 'form.is_graded') {
            if ($this->form->is_graded) {
                $this->form->card_condition = null;
            } else {
                $this->form->grading_company = null;
                $this->form->grade = null;
            }

            $this->resetErrorBag(['form.card_condition', 'form.grading_company', 'form.grade']);
        }
    }

    public function save(): void
    {
        // On revérifie à l'envoi : une requête Livewire peut être rejouée sans passer par la page
        $this->authorize('create', Listing::class);

        // Une option « Choisir… » renvoie une chaîne vide : on la ramène à null (« non renseigné »)
        $data = array_map(fn($value) => $value === '' ? null : $value, $this->form->validate());

        app(CreateListing::class)->handle(auth()->user(), $data, $this->form->photos);

        session()->flash('status', 'Votre annonce est publiée.');

        // La fiche annonce (tâche n° 18) n'existe pas encore : retour au tableau de bord
        $this->redirect(route('dashboard', absolute: false), navigate: true);
    }
}; ?>

<section class="mx-auto w-full max-w-2xl space-y-6">
  <div>
    <flux:heading size="xl" level="1">Vendre une carte</flux:heading>
    <flux:subheading>Étape {{ $step }} sur 4</flux:subheading>
  </div>

  <form wire:submit="save" class="space-y-6">
    {{-- Étape 1 : la carte de référence du catalogue (RG-04) --}}
    @if ($step === 1)
      @if ($this->selectedCard)
        <div class="flex items-start gap-4 rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
          @if ($this->selectedCard->image)
            {{-- Clic sur l'image : la carte en grand, pour vérifier que c'est bien la bonne --}}
            <flux:modal.trigger name="card-preview">
              <button type="button" class="shrink-0 cursor-zoom-in" title="Voir la carte en grand">
                <img src="{{ $this->selectedCard->imageUrl('low') }}" alt="{{ $this->selectedCard->displayName() }}"
                  class="w-32 rounded-md shadow">
              </button>
            </flux:modal.trigger>
          @endif
          <div class="flex-1 space-y-1">
            <p class="text-lg font-medium">{{ $this->selectedCard->displayName() }}</p>
            @if ($this->selectedCard->name_fr)
              <p class="text-sm text-zinc-500">{{ $this->selectedCard->name }}</p>
            @endif
            <p class="text-sm text-zinc-500">
              {{ $this->selectedCard->set->displayName() }} · n° {{ $this->selectedCard->number }}
              @if ($this->selectedCard->rarity)
                · {{ $this->selectedCard->rarity->label() }}
              @endif
            </p>
            @if ($this->selectedCard->image)
              <p class="text-xs text-zinc-400">Cliquez sur l'image pour l'agrandir.</p>
            @endif
          </div>
          <flux:button size="sm" wire:click="$set('form.card_id', null)">Changer</flux:button>
        </div>

        @if ($this->selectedCard->image)
          <flux:modal name="card-preview" class="max-w-md">
            <img src="{{ $this->selectedCard->imageUrl('high') }}" alt="{{ $this->selectedCard->displayName() }}"
              class="w-full rounded-lg">
          </flux:modal>
        @endif
      @else
        <flux:input wire:model.live.debounce.300ms="cardSearch" label="Carte"
          placeholder="Nom de la carte et/ou extension, ex. « Dracaufeu Set de Base »" autocomplete="off" />

        @if ($this->cards->isNotEmpty())
          <ul
            class="divide-y divide-zinc-200 rounded-lg border border-zinc-200 dark:divide-zinc-700 dark:border-zinc-700">
            @foreach ($this->cards as $card)
              <li wire:key="card-{{ $card->id }}">
                <button type="button" wire:click="selectCard({{ $card->id }})"
                  class="flex w-full items-center gap-3 px-3 py-2 text-left hover:bg-zinc-50 dark:hover:bg-zinc-800">
                  @if ($card->image)
                    <img src="{{ $card->imageUrl('low') }}" alt="" loading="lazy" class="w-12 rounded">
                  @endif
                  <span>
                    <span class="block font-medium">{{ $card->displayName() }}</span>
                    <span class="block text-sm text-zinc-500">
                      @if ($card->name_fr)
                        {{ $card->name }} ·
                      @endif
                      {{ $card->set->displayName() }} · n° {{ $card->number }}
                    </span>
                  </span>
                </button>
              </li>
            @endforeach
          </ul>
        @elseif (mb_strlen(trim($cardSearch)) >= 2)
          <p class="text-sm text-zinc-500">Aucune carte trouvée dans le catalogue.</p>
        @endif

        <flux:error name="form.card_id" />
      @endif
    @endif

    {{-- Étape 2 : l'exemplaire (RG-05 à RG-07) --}}
    @if ($step === 2)
      <flux:checkbox wire:model.live="form.is_graded" label="Carte gradée (PSA, CGC…)" />

      @if ($form->is_graded)
        <div class="grid gap-4 sm:grid-cols-2">
          <flux:select wire:model.live="form.grading_company" label="Organisme de gradation">
            <flux:select.option value="">Choisir…</flux:select.option>
            @foreach (GradingCompany::cases() as $company)
              <flux:select.option value="{{ $company->value }}">{{ $company->label() }}</flux:select.option>
            @endforeach
          </flux:select>
          <flux:input wire:model.blur="form.grade" label="Note" type="number" min="1" max="10"
            step="0.5" />
        </div>
      @else
        <flux:select wire:model.live="form.card_condition" label="État">
          <flux:select.option value="">Choisir…</flux:select.option>
          @foreach (CardCondition::cases() as $condition)
            <flux:select.option value="{{ $condition->value }}">{{ $condition->label() }}</flux:select.option>
          @endforeach
        </flux:select>
      @endif

      <div class="grid gap-4 sm:grid-cols-2">
        <flux:select wire:model.live="form.edition" label="Édition">
          <flux:select.option value="">Choisir…</flux:select.option>
          @foreach (Edition::cases() as $edition)
            <flux:select.option value="{{ $edition->value }}">{{ $edition->label() }}</flux:select.option>
          @endforeach
        </flux:select>
        <flux:select wire:model.live="form.language" label="Langue">
          <flux:select.option value="">Choisir…</flux:select.option>
          @foreach (Language::cases() as $language)
            <flux:select.option value="{{ $language->value }}">{{ $language->label() }}</flux:select.option>
          @endforeach
        </flux:select>
      </div>
    @endif

    {{-- Étape 3 : les photos (RG-08) --}}
    @if ($step === 3)
      <div class="space-y-2">
        <flux:label>Photos (2 à 8 : la première est le recto, la deuxième le verso)</flux:label>
        <input type="file" wire:model="form.photos" multiple accept="image/jpeg,image/png,image/webp"
          class="block w-full text-sm">
        <p class="text-sm text-zinc-500">JPEG, PNG ou WebP, 5 Mo maximum par photo.</p>
        <div wire:loading wire:target="form.photos" class="text-sm text-zinc-500">Envoi en cours…</div>
      </div>

      @if ($form->photos)
        <div class="grid grid-cols-4 gap-3">
          @foreach ($form->photos as $index => $photo)
            <div wire:key="photo-{{ $index }}" class="relative">
              @if ($photo->isPreviewable())
                <img src="{{ $photo->temporaryUrl() }}" alt="Photo {{ $index + 1 }}"
                  class="aspect-[5/7] w-full rounded object-cover">
              @endif
              <span class="absolute left-1 top-1 rounded bg-black/60 px-1 text-xs text-white">
                {{ $index === 0 ? 'Recto' : ($index === 1 ? 'Verso' : $index + 1) }}
              </span>
              <button type="button" wire:click="removePhoto({{ $index }})"
                class="absolute right-1 top-1 rounded bg-black/60 px-1 text-xs text-white">Retirer</button>
            </div>
          @endforeach
        </div>
      @endif

      <flux:error name="form.photos" />
      @foreach ($errors->get('form.photos.*') as $messages)
        @foreach ($messages as $message)
          <p class="text-sm text-red-600">{{ $message }}</p>
        @endforeach
      @endforeach
    @endif

    {{-- Étape 4 : prix et envoi (RG-09) --}}
    @if ($step === 4)
      <flux:input wire:model.blur="form.price" label="Prix (€)" type="number" min="1" max="10000"
        step="0.01" placeholder="12.50" />
      <flux:select wire:model.live="form.shipping_method" label="Mode d'envoi">
        <flux:select.option value="">Choisir…</flux:select.option>
        @foreach (ShippingMethod::cases() as $method)
          <flux:select.option value="{{ $method->value }}">{{ $method->label() }}</flux:select.option>
        @endforeach
      </flux:select>
      <flux:textarea wire:model="form.description" label="Description (facultatif)" rows="4"
        placeholder="Défauts visibles, provenance… (2 000 caractères maximum)" />
    @endif

    <div class="flex justify-between">
      @if ($step > 1)
        <flux:button type="button" wire:click="previous">Précédent</flux:button>
      @else
        <span></span>
      @endif

      @if ($step < 4)
        <flux:button type="button" variant="primary" wire:click="next">Suivant</flux:button>
      @else
        <flux:button type="submit" variant="primary">Publier l'annonce</flux:button>
      @endif
    </div>
  </form>
</section>
