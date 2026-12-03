<?php

use App\Enums\CardCondition;
use App\Enums\CardRarity;
use App\Enums\Edition;
use App\Enums\Language;
use App\Models\Listing;
use App\Models\Set;
use App\Queries\ListingSearch;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * Recherche d'annonces (tâche n° 19, US-02) : texte, filtres, tri et pagination.
 * Chaque filtre est une propriété #[Url] : il apparaît dans l'adresse (?etats[0]=very_good&tri=price_asc),
 * qui se partage, se met en favori et survit au retour arrière.
 * Les valeurs venant de l'URL sont brutes : ListingSearch ne garde que celles d'une liste blanche.
 */
new #[Layout('components.layouts.public')] #[Title('Recherche')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $q = '';

    /** @var array<int, string> ids d'extensions */
    #[Url(as: 'extensions')]
    public array $sets = [];

    /** @var array<int, string> */
    #[Url(as: 'raretes')]
    public array $rarities = [];

    /** @var array<int, string> */
    #[Url(as: 'etats')]
    public array $conditions = [];

    /** @var array<int, string> */
    #[Url]
    public array $editions = [];

    /** @var array<int, string> */
    #[Url(as: 'langues')]
    public array $languages = [];

    /** Prix en euros, saisis tels quels (« 10 », « 12.50 ») */
    #[Url(as: 'prix_min', except: '')]
    public string $minPrice = '';

    #[Url(as: 'prix_max', except: '')]
    public string $maxPrice = '';

    #[Url(as: 'gradees', except: false)]
    public bool $gradedOnly = false;

    #[Url(as: 'tri', except: 'recent')]
    public string $sort = 'recent';

    /** Libellés des tris : les clés sont celles de la liste blanche ListingSearch::SORTS. */
    public const SORT_LABELS = [
        'recent' => 'Plus récentes',
        'price_asc' => 'Prix croissant',
        'price_desc' => 'Prix décroissant',
    ];

    /** Propriétés qu'une étiquette de filtre peut vider (liste blanche pour removeFilter). */
    private const ARRAY_FILTERS = ['sets', 'rarities', 'conditions', 'editions', 'languages'];

    private const TEXT_FILTERS = ['q', 'minPrice', 'maxPrice'];

    public function search(): ListingSearch
    {
        return new ListingSearch(text: $this->q, sets: $this->sets, rarities: $this->rarities, conditions: $this->conditions, editions: $this->editions, languages: $this->languages, minPrice: $this->minPrice, maxPrice: $this->maxPrice, gradedOnly: $this->gradedOnly, sort: $this->sort);
    }

    /**
     * @return LengthAwarePaginator<int, Listing>
     */
    #[Computed]
    public function listings(): LengthAwarePaginator
    {
        return $this->search()->query()->paginate(12);
    }

    /**
     * Titre de la page : « 24 annonces pour « Dracaufeu » ». Échappé par {{ }} à l'affichage.
     */
    public function heading(): string
    {
        $total = $this->listings->total();
        $heading = $total . ' ' . ($total > 1 ? 'annonces' : 'annonce');

        return trim($this->q) === '' ? $heading : $heading . ' pour « ' . trim($this->q) . ' »';
    }

    /**
     * Extensions proposées dans les filtres, par date de sortie.
     *
     * @return Collection<int, Set>
     */
    #[Computed]
    public function allSets(): Collection
    {
        return Set::query()->orderBy('released_at')->get();
    }

    /**
     * Filtres actifs, affichés en étiquettes qu'un clic retire.
     *
     * @return list<array{label: string, property: string, value: string}>
     */
    #[Computed]
    public function activeFilters(): array
    {
        $chips = [];
        $sets = $this->allSets->keyBy('id');

        foreach ($this->sets as $id) {
            if ($set = $sets->get((int) $id)) {
                $chips[] = ['label' => $set->displayName(), 'property' => 'sets', 'value' => (string) $id];
            }
        }

        $enumFilters = ['rarities' => CardRarity::class, 'conditions' => CardCondition::class, 'editions' => Edition::class, 'languages' => Language::class];

        foreach ($enumFilters as $property => $enum) {
            foreach ($this->{$property} as $value) {
                // tryFrom : une valeur inconnue venue de l'URL n'affiche pas d'étiquette (elle est déjà ignorée par la recherche)
                if (is_string($value) && ($case = $enum::tryFrom($value))) {
                    $chips[] = ['label' => $case->label(), 'property' => $property, 'value' => $value];
                }
            }
        }

        if (is_numeric($this->minPrice)) {
            $chips[] = ['label' => 'Dès ' . $this->minPrice . ' €', 'property' => 'minPrice', 'value' => ''];
        }
        if (is_numeric($this->maxPrice)) {
            $chips[] = ['label' => 'Jusqu\'à ' . $this->maxPrice . ' €', 'property' => 'maxPrice', 'value' => ''];
        }
        if ($this->gradedOnly) {
            $chips[] = ['label' => 'Cartes gradées', 'property' => 'gradedOnly', 'value' => ''];
        }

        return $chips;
    }

    /**
     * Toute modification d'un filtre ou du tri ramène à la page 1 : la page 5 d'une ancienne recherche n'a plus de sens.
     */
    public function updated(string $property): void
    {
        if (!str_starts_with($property, 'paginators')) {
            $this->resetPage();
        }
    }

    /**
     * Retire un filtre (clic sur son étiquette). Le nom de propriété vient du navigateur :
     * il doit faire partie des listes blanches, sinon rien n'est modifié.
     */
    public function removeFilter(string $property, string $value = ''): void
    {
        if (in_array($property, self::ARRAY_FILTERS, true)) {
            $this->{$property} = array_values(array_diff($this->{$property}, [$value]));
        } elseif (in_array($property, self::TEXT_FILTERS, true)) {
            $this->{$property} = '';
        } elseif ($property === 'gradedOnly') {
            $this->gradedOnly = false;
        }

        $this->resetPage();
    }

    /**
     * « Réinitialiser les filtres » : garde le texte cherché et le tri.
     */
    public function resetFilters(): void
    {
        $this->reset([...self::ARRAY_FILTERS, 'minPrice', 'maxPrice', 'gradedOnly']);
        $this->resetPage();
    }
}; ?>

<div x-data="{ filtersOpen: false }" class="max-w-page mx-auto w-full px-4 py-8 sm:px-6">
  <nav aria-label="Fil d'Ariane" class="text-sm text-zinc-500">
    <a href="{{ route('home') }}" class="hover:text-brand" wire:navigate>Accueil</a> / Recherche
  </nav>

  <h1 class="mt-3 text-2xl font-bold sm:text-3xl">{{ $this->heading() }}</h1>

  <div class="mt-8 grid gap-8 md:grid-cols-[280px_1fr]">
    {{-- Filtres : colonne à gauche sur desktop, panneau dépliable sur mobile --}}
    <aside x-show="filtersOpen" x-cloak class="md:block! self-start rounded-lg border border-zinc-200 p-6"
      aria-label="Filtres">
      <div class="space-y-6">
        <flux:checkbox.group wire:model.live="sets" label="Extension">
          @foreach ($this->allSets as $set)
            <flux:checkbox value="{{ $set->id }}" label="{{ $set->displayName() }}"
              wire:key="set-{{ $set->id }}" />
          @endforeach
        </flux:checkbox.group>

        <flux:checkbox.group wire:model.live="rarities" label="Rareté">
          @foreach (CardRarity::cases() as $rarity)
            <flux:checkbox value="{{ $rarity->value }}" label="{{ $rarity->label() }}" />
          @endforeach
        </flux:checkbox.group>

        <flux:fieldset>
          <flux:legend>Prix (€)</flux:legend>
          <div class="grid grid-cols-2 gap-2">
            <flux:input wire:model.live.debounce.500ms="minPrice" type="number" min="0" step="1"
              placeholder="Min" aria-label="Prix minimum" />
            <flux:input wire:model.live.debounce.500ms="maxPrice" type="number" min="0" step="1"
              placeholder="Max" aria-label="Prix maximum" />
          </div>
        </flux:fieldset>

        <flux:checkbox.group wire:model.live="conditions" label="État">
          @foreach (CardCondition::cases() as $condition)
            <flux:checkbox value="{{ $condition->value }}" label="{{ $condition->label() }}" />
          @endforeach
        </flux:checkbox.group>

        <flux:checkbox.group wire:model.live="editions" label="Édition">
          @foreach (Edition::cases() as $edition)
            <flux:checkbox value="{{ $edition->value }}" label="{{ $edition->label() }}" />
          @endforeach
        </flux:checkbox.group>

        <flux:checkbox.group wire:model.live="languages" label="Langue">
          @foreach (Language::cases() as $language)
            <flux:checkbox value="{{ $language->value }}" label="{{ $language->label() }}" />
          @endforeach
        </flux:checkbox.group>

        <flux:fieldset>
          <flux:legend>Carte gradée</flux:legend>
          <flux:checkbox wire:model.live="gradedOnly" label="Uniquement les cartes gradées" />
        </flux:fieldset>

        <flux:button wire:click="resetFilters" class="w-full">Réinitialiser les filtres</flux:button>
      </div>
    </aside>

    <section aria-label="Résultats" class="min-w-0 space-y-6">
      <div class="flex flex-wrap items-center gap-2">
        <flux:button class="md:hidden" icon="adjustments-horizontal" x-on:click="filtersOpen = ! filtersOpen"
          x-bind:aria-expanded="filtersOpen">
          Filtres ({{ count($this->activeFilters) }})
        </flux:button>

        {{-- Étiquettes des filtres actifs. property et value sont insérées dans wire:click : elles viennent
             uniquement de activeFilters(), donc de listes blanches (cas d'enum, ids d'extensions existantes),
             jamais d'un texte libre de l'URL qui pourrait casser l'expression. --}}
        @foreach ($this->activeFilters as $chip)
          <button type="button" wire:click="removeFilter('{{ $chip['property'] }}', '{{ $chip['value'] }}')"
            wire:key="chip-{{ $chip['property'] }}-{{ $chip['value'] }}"
            class="bg-brand hover:bg-brand-hover rounded-full px-3 py-1 text-xs font-semibold text-white"
            aria-label="Retirer le filtre {{ $chip['label'] }}">
            {{ $chip['label'] }} ×
          </button>
        @endforeach

        <div class="ml-auto w-52">
          <flux:select wire:model.live="sort" aria-label="Trier les annonces">
            @foreach ($this::SORT_LABELS as $key => $label)
              <flux:select.option value="{{ $key }}">Trier : {{ Str::lower($label) }}</flux:select.option>
            @endforeach
          </flux:select>
        </div>
      </div>

      @if ($this->listings->isEmpty())
        <div class="rounded-lg border border-dashed border-zinc-300 p-12 text-center">
          <p class="font-semibold">Aucune annonce ne correspond à votre recherche.</p>
          <p class="mt-1 text-sm text-zinc-500">Essayez d'élargir vos filtres ou de chercher un autre nom.</p>
          @if ($this->activeFilters !== [])
            <flux:button wire:click="resetFilters" class="mt-4">Réinitialiser les filtres</flux:button>
          @endif
        </div>
      @else
        {{-- Pendant le rechargement, les résultats s'estompent : l'utilisateur voit que son filtre est pris en compte --}}
        <div class="grid gap-6 sm:grid-cols-2 lg:grid-cols-3" wire:loading.class="opacity-50">
          @foreach ($this->listings as $listing)
            {{-- Le lien vers la fiche annonce s'ajoutera avec la tâche n° 18 --}}
            <x-listing-card :listing="$listing" wire:key="listing-{{ $listing->id }}" />
          @endforeach
        </div>

        <flux:pagination :paginator="$this->listings" />
      @endif
    </section>
  </div>
</div>
