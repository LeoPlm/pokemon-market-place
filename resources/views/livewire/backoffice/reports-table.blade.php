<?php

use App\Actions\Moderation\ConfirmHiding;
use App\Actions\Moderation\DismissReport;
use App\Actions\Moderation\HideContent;
use App\Actions\Moderation\RestoreContent;
use App\Enums\ListingStatus;
use App\Enums\ReportStatus;
use App\Models\Report;
use Illuminate\Database\Eloquent\Collection;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Volt\Component;

/*
 * Signalements à traiter (US-20), utilisé par le tableau de bord (5 derniers) et la page Signalements (tous).
 * Pour chaque signalement : voir l'élément, le masquer avec un motif (RG-12 : l'auteur est prévenu) ou classer.
 */
new class extends Component {
    #[Locked]
    public ?int $limit = null;

    /** Signalement dont on saisit le motif de masquage. */
    public ?int $hidingId = null;

    public string $reason = '';

    public ?string $notice = null;

    /**
     * @return Collection<int, Report>
     */
    #[Computed]
    public function reports(): Collection
    {
        return Report::query()
            ->where('status', ReportStatus::Pending)
            ->with(['reporter', 'listing.card.set', 'comment.user', 'comment.listing'])
            ->latest()
            ->latest('id')
            ->when($this->limit, fn($q) => $q->limit($this->limit))
            ->get();
    }

    public function startHiding(int $reportId): void
    {
        [$this->hidingId, $this->reason] = [$reportId, ''];
        $this->resetValidation();
    }

    public function cancelHiding(): void
    {
        $this->reset('hidingId', 'reason');
    }

    public function hide(HideContent $hide): void
    {
        $report = Report::findOrFail($this->hidingId);
        $this->authorize('handle', $report);
        $target = $report->listing ?? $report->comment;
        $this->authorize('hide', $target);

        $this->validate(['reason' => ['required', 'string', 'min:5', 'max:500']], [], ['reason' => 'motif']);
        $hide->handle(auth()->user(), $target, trim($this->reason));

        $this->notice = 'Contenu masqué : l\'auteur a reçu le motif.';
        $this->reset('hidingId', 'reason');
        unset($this->reports);
    }

    /** Annonce masquée automatiquement (RG-13) : le modérateur confirme le masquage… */
    public function confirmHiding(int $reportId, ConfirmHiding $confirm): void
    {
        $report = Report::findOrFail($reportId);
        $this->authorize('handle', $report);
        abort_unless($report->listing?->status === ListingStatus::Hidden, 403);

        $confirm->handle(auth()->user(), $report->listing);
        $this->notice = 'Masquage confirmé.';
        unset($this->reports);
    }

    /** … ou réaffiche l'annonce, et ses signalements sont classés. */
    public function restore(int $reportId, RestoreContent $restore): void
    {
        $report = Report::findOrFail($reportId);
        $this->authorize('handle', $report);
        abort_if($report->listing === null, 404);
        $this->authorize('unhide', $report->listing);

        $restore->handle(auth()->user(), $report->listing);
        $this->notice = 'Annonce réaffichée : ses signalements sont classés.';
        unset($this->reports);
    }

    public function dismiss(int $reportId, DismissReport $dismiss): void
    {
        $report = Report::findOrFail($reportId);
        $this->authorize('handle', $report);

        $dismiss->handle(auth()->user(), $report);
        $this->notice = 'Signalement classé sans suite.';
        unset($this->reports);
    }
}; ?>

<div class="space-y-3">
  @if ($notice)
    <flux:callout variant="success" icon="check-circle" :heading="$notice" />
  @endif

  @if ($this->reports->isEmpty())
    <p class="rounded-lg border border-dashed border-zinc-300 px-6 py-8 text-center text-sm text-zinc-500">
      Aucun signalement à traiter.
    </p>
  @else
    <div class="overflow-x-auto rounded-lg border border-zinc-200">
      <table class="w-full text-left text-sm">
        <thead class="bg-brand-soft text-xs font-semibold text-zinc-900">
          <tr>
            <th scope="col" class="px-4 py-3">Date</th>
            <th scope="col" class="px-4 py-3">Élément signalé</th>
            <th scope="col" class="px-4 py-3">Motif</th>
            <th scope="col" class="px-4 py-3">Signalé par</th>
            <th scope="col" class="px-4 py-3">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-zinc-100">
          @foreach ($this->reports as $report)
            @php
              $listing = $report->listing ?? $report->comment?->listing;
              $autoHidden = $report->listing?->status === ListingStatus::Hidden;
              $hideable = $report->listing
                  ? auth()->user()->can('hide', $report->listing)
                  : auth()->user()->can('hide', $report->comment);
            @endphp
            <tr wire:key="report-{{ $report->id }}">
              <td class="whitespace-nowrap px-4 py-3">{{ $report->created_at->timezone('Europe/Paris')->format('d/m') }}
              </td>
              <td class="px-4 py-3">
                @if ($report->listing)
                  Annonce « {{ $report->listing->card->title() }} »
                  @if ($autoHidden)
                    <flux:badge color="red" size="sm">Masquée automatiquement</flux:badge>
                  @endif
                @else
                  Commentaire de {{ $report->comment->user->username }} :
                  <span class="text-zinc-500">« {{ Str::limit($report->comment->content, 60) }} »</span>
                @endif
              </td>
              <td class="px-4 py-3">
                {{ $report->reason }}
                @if ($report->description)
                  <p class="text-xs text-zinc-500">{{ Str::limit($report->description, 80) }}</p>
                @endif
              </td>
              <td class="px-4 py-3">{{ $report->reporter->username }}</td>
              <td class="px-4 py-3">
                <div class="flex flex-wrap gap-2">
                  <flux:button size="xs" :href="$listing->url()" target="_blank">Voir</flux:button>
                  @if ($hideable)
                    <flux:button size="xs" variant="primary" wire:click="startHiding({{ $report->id }})">Masquer
                    </flux:button>
                  @endif
                  @if ($autoHidden)
                    <flux:button size="xs" variant="primary" wire:click="confirmHiding({{ $report->id }})">
                      Confirmer le
                      masquage</flux:button>
                    <flux:button size="xs" wire:click="restore({{ $report->id }})">Réafficher</flux:button>
                  @else
                    <flux:button size="xs" wire:click="dismiss({{ $report->id }})">Classer</flux:button>
                  @endif
                </div>
              </td>
            </tr>
            @if ($hidingId === $report->id)
              <tr wire:key="hide-{{ $report->id }}">
                <td colspan="5" class="bg-zinc-50 px-4 py-4">
                  <form wire:submit="hide" class="flex flex-col gap-3 sm:flex-row sm:items-start">
                    <div class="flex-1">
                      <flux:input wire:model="reason" label="Motif communiqué à l'auteur"
                        placeholder="Ex. : photos ne correspondant pas à la carte vendue" required />
                    </div>
                    <div class="flex gap-2 sm:pt-6">
                      <flux:button type="submit" variant="primary">Masquer</flux:button>
                      <flux:button wire:click="cancelHiding">Annuler</flux:button>
                    </div>
                  </form>
                </td>
              </tr>
            @endif
          @endforeach
        </tbody>
      </table>
    </div>
  @endif
</div>
