{{-- L'exemplaire (RG-05 à RG-07) : partagé par la création et la modification d'une annonce --}}
@use('App\Enums\CardCondition')
@use('App\Enums\Edition')
@use('App\Enums\GradingCompany')
@use('App\Enums\Language')

<flux:checkbox wire:model.live="form.is_graded" label="Carte gradée (PSA, CGC…)" />

@if ($form->is_graded)
  <div class="grid gap-4 sm:grid-cols-2">
    <flux:select wire:model.live="form.grading_company" label="Organisme de gradation">
      <flux:select.option value="">Choisir…</flux:select.option>
      @foreach (GradingCompany::cases() as $company)
        <flux:select.option value="{{ $company->value }}">{{ $company->label() }}</flux:select.option>
      @endforeach
    </flux:select>
    <flux:input wire:model.blur="form.grade" label="Note" type="number" min="1" max="10" step="0.5" />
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
