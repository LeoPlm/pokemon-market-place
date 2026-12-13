{{-- Prix et envoi (RG-09) : partagé par la création et la modification d'une annonce --}}
@use('App\Enums\ShippingMethod')

<flux:input wire:model.blur="form.price" label="Prix (€)" type="number" min="1" max="10000" step="0.01"
  placeholder="12.50" />
<flux:select wire:model.live="form.shipping_method" label="Mode d'envoi">
  <flux:select.option value="">Choisir…</flux:select.option>
  @foreach (ShippingMethod::cases() as $method)
    <flux:select.option value="{{ $method->value }}">{{ $method->label() }}</flux:select.option>
  @endforeach
</flux:select>
<flux:textarea wire:model="form.description" label="Description (facultatif)" rows="4"
  placeholder="Défauts visibles, provenance… (2 000 caractères maximum)" />
