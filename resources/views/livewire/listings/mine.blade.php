<?php

use App\Enums\ListingStatus;
use App\Exceptions\InvalidListingTransition;
use App\Models\Listing;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Url;
use Livewire\Volt\Component;
use Livewire\WithPagination;

/*
 * « Mes annonces » (tâche n° 17) : les annonces du vendeur connecté, filtrées par statut,
 * avec les actions permises par son statut : modifier, retirer, remettre en vente (RG-10).
 * Chaque action repasse par la ListingPolicy, puis par la machine à états (Listing::transitionTo).
 */
new class extends Component {
    use WithPagination;

    /** Filtre par statut, gardé dans l'URL (?statut=withdrawn) : la page reste partageable et le retour arrière marche. */
    #[Url(as: 'statut')]
    public string $status = '';

    /** Message de confirmation ou d'erreur de la dernière action. */
    public ?string $notice = null;

    public bool $noticeIsError = false;

    /**
     * Les annonces du vendeur connecté, et uniquement les siennes : la requête part de sa relation listings().
     *
     * @return LengthAwarePaginator<int, Listing>
     */
    #[Computed]
    public function listings(): LengthAwarePaginator
    {
        // Liste blanche : tryFrom renvoie null pour une valeur inconnue dans l'URL, qui affiche alors tout
        $status = ListingStatus::tryFrom($this->status);

        return auth()
            ->user()
            ->listings()
            // Chargement anticipé (eager loading) : 3 requêtes au total au lieu de 2 par ligne affichée
            ->with(['card.set', 'photos' => fn(HasMany $photos) => $photos->where('position', 1)])
            ->when($status, fn($query) => $query->where('status', $status))
            ->latest()
            ->latest('id')
            ->paginate(10);
    }

    /**
     * Nombre d'annonces par statut, pour les onglets : une seule requête GROUP BY.
     *
     * @return Collection<string, int>
     */
    #[Computed]
    public function counts(): Collection
    {
        return auth()->user()->listings()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->map(fn($total) => (int) $total);
    }

    /**
     * Changer d'onglet ramène à la première page.
     */
    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function withdraw(int $listingId): void
    {
        $this->changeStatus($listingId, 'withdraw', ListingStatus::Withdrawn, 'L\'annonce est retirée de la vente.');
    }

    public function republish(int $listingId): void
    {
        $this->changeStatus($listingId, 'republish', ListingStatus::Available, 'L\'annonce est de nouveau en vente.');
    }

    /**
     * Deux contrôles côté serveur, dans cet ordre :
     * 1. la policy : est-ce SON annonce, et a-t-il le droit de faire cette action ? (sinon 403) ;
     * 2. la machine à états : la transition est-elle permise depuis le statut réel en base ?
     *    Elle échoue si un acheteur a réservé l'annonce entre l'affichage de la page et le clic.
     */
    private function changeStatus(int $listingId, string $ability, ListingStatus $to, string $success): void
    {
        $listing = Listing::findOrFail($listingId);
        $this->authorize($ability, $listing);

        try {
            $listing->transitionTo($to);
            [$this->notice, $this->noticeIsError] = [$success, false];
        } catch (InvalidListingTransition) {
            [$this->notice, $this->noticeIsError] = ['Cette annonce a changé de statut entre-temps : action annulée.', true];
        }

        unset($this->listings, $this->counts); // recalcul des propriétés #[Computed] au prochain affichage
    }
}; ?>

<section class="w-full space-y-6">
  <div class="flex items-center justify-between gap-4">
    <div>
      <flux:heading size="xl" level="1">Mes annonces</flux:heading>
      <flux:subheading>Une annonce se modifie ou se retire tant qu'elle n'est ni réservée ni vendue.</flux:subheading>
    </div>
    @can('create', Listing::class)
      <flux:button variant="primary" icon="plus" :href="route('listings.create')" wire:navigate>Vendre une carte
      </flux:button>
    @endcan
  </div>

  @if (session('status'))
    <flux:callout variant="success" icon="check-circle" :heading="session('status')" />
  @endif

  @if ($notice)
    <flux:callout :variant="$noticeIsError ? 'danger' : 'success'" :icon="$noticeIsError ? 'x-circle' : 'check-circle'"
      :heading="$notice" />
  @endif

  {{-- Onglets par statut --}}
  <div class="flex flex-wrap gap-2">
    <flux:button size="sm" :variant="$status === '' ? 'primary' : 'ghost'" wire:click="$set('status', '')">
      Toutes ({{ $this->counts->sum() }})
    </flux:button>
    @foreach (ListingStatus::cases() as $tab)
      <flux:button size="sm" :variant="$status === $tab->value ? 'primary' : 'ghost'"
        wire:click="$set('status', '{{ $tab->value }}')" wire:key="tab-{{ $tab->value }}">
        {{ $tab->label() }} ({{ $this->counts->get($tab->value, 0) }})
      </flux:button>
    @endforeach
  </div>

  @if ($this->listings->isEmpty())
    <p class="py-12 text-center text-zinc-500">Aucune annonce ici pour l'instant.</p>
  @else
    <flux:table :paginate="$this->listings">
      <flux:table.columns>
        <flux:table.column>Carte</flux:table.column>
        <flux:table.column>Exemplaire</flux:table.column>
        <flux:table.column>Prix</flux:table.column>
        <flux:table.column>Statut</flux:table.column>
        <flux:table.column>Publiée le</flux:table.column>
        <flux:table.column></flux:table.column>
      </flux:table.columns>

      <flux:table.rows>
        @foreach ($this->listings as $listing)
          <flux:table.row :key="$listing->id">
            <flux:table.cell>
              <div class="flex items-center gap-3">
                @if ($photo = $listing->photos->first())
                  <img src="{{ $photo->thumbnailUrl() }}" alt="" class="h-14 w-10 rounded object-cover">
                @elseif ($listing->card->image)
                  <img src="{{ $listing->card->imageUrl('low') }}" alt=""
                    class="h-14 w-10 rounded object-cover">
                @endif
                <div>
                  <p class="font-medium">{{ $listing->card->displayName() }}</p>
                  <p class="text-sm text-zinc-500">{{ $listing->card->set->displayName() }} · n°
                    {{ $listing->card->number }}</p>
                </div>
              </div>
            </flux:table.cell>
            <flux:table.cell>
              @if ($listing->is_graded)
                {{ $listing->grading_company?->label() }} {{ $listing->grade }}
              @else
                {{ $listing->card_condition?->label() }}
              @endif
              <span class="block text-sm text-zinc-500">{{ $listing->edition->label() }} ·
                {{ $listing->language->label() }}</span>
            </flux:table.cell>
            <flux:table.cell variant="strong">{{ $listing->formattedPrice() }}</flux:table.cell>
            <flux:table.cell>
              <flux:badge size="sm" :color="$listing->status->color()" inset="top bottom">
                {{ $listing->status->label() }}</flux:badge>
            </flux:table.cell>
            <flux:table.cell>{{ $listing->created_at->format('d/m/Y') }}</flux:table.cell>
            <flux:table.cell align="end">
              <div class="flex justify-end gap-2">
                @can('update', $listing)
                  <flux:button size="sm" icon="pencil-square" :href="route('listings.edit', $listing)"
                    wire:navigate>
                    Modifier</flux:button>
                @endcan
                @can('withdraw', $listing)
                  <flux:button size="sm" variant="danger" wire:click="withdraw({{ $listing->id }})"
                    wire:confirm="Retirer cette annonce de la vente ? Vous pourrez la remettre en vente plus tard.">
                    Retirer</flux:button>
                @endcan
                @can('republish', $listing)
                  <flux:button size="sm" variant="primary" wire:click="republish({{ $listing->id }})">
                    Remettre en vente</flux:button>
                @endcan
              </div>
            </flux:table.cell>
          </flux:table.row>
        @endforeach
      </flux:table.rows>
    </flux:table>
  @endif
</section>
