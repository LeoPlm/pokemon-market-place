{{--
  Pastille d'information (maquette « Fiche annonce ») : état, édition, langue, rareté, rôle.
  <x-badge tone="success">Très bon état</x-badge>

  Tons de la piste C :
  - success   : état de la carte (vert)
  - highlight : mise en avant, ex. 1ʳᵉ édition (ambre)
  - neutral   : information simple, ex. langue (ardoise)
  - brand     : rareté (sarcelle clair)
  - solid     : badge plein, ex. « Vendeur » dans les commentaires
--}}
@props(['tone' => 'neutral'])

@php
  $tones = [
      'success' => 'bg-green-100 text-green-800',
      'highlight' => 'bg-highlight text-amber-950',
      'neutral' => 'bg-zinc-100 text-zinc-700',
      'brand' => 'bg-brand-muted text-brand-hover',
      'solid' => 'bg-brand font-semibold text-white',
  ];
@endphp

<span
  {{ $attributes->class(['inline-flex items-center rounded-2xl px-3 py-1.5 text-xs leading-none', $tones[$tone] ?? $tones['neutral']]) }}>{{ $slot }}</span>
