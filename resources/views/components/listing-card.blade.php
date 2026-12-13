{{--
  Carte d'annonce (composant Figma « Carte annonce ») : accueil, recherche, profil vendeur.
  <x-listing-card :listing="$listing" />  ou, avec un lien :  <x-listing-card :listing="$listing" :href="…" />

  Relations à charger à l'avance pour éviter une requête par carte (problème N+1) :
  Listing::with(['card.set', 'seller' => fn ($q) => $q->withRating(), 'photos' => fn ($q) => $q->where('position', 1)])
--}}
@props(['listing', 'href' => null])

@php
  $card = $listing->card;
  $photo = $listing->photos->first();
  $title = $card->title();
@endphp

<article
  {{ $attributes->class('group relative flex flex-col overflow-hidden rounded-lg border border-zinc-200 bg-white transition hover:shadow-md') }}>
  <div class="aspect-[14/15] bg-zinc-100">
    @if ($photo)
      <img src="{{ $photo->thumbnailUrl() }}" alt="Photo de l'annonce : {{ $title }}" loading="lazy"
        class="size-full object-cover">
    @elseif ($card->image)
      {{-- Pas de photo (cas impossible en production, RG-08) : image officielle de la carte --}}
      <img src="{{ $card->imageUrl('low') }}" alt="{{ $title }}" loading="lazy" class="size-full object-contain p-4">
    @endif
  </div>

  <div class="flex flex-col gap-1.5 px-4 pb-4 pt-2">
    <h3 class="truncate font-sans text-[15px] font-semibold text-zinc-900" title="{{ $title }}">
      @if ($href)
        {{-- Le lien couvre toute la carte (after:absolute), tout en restant un seul lien pour les lecteurs d'écran --}}
        <a href="{{ $href }}" class="after:absolute after:inset-0" wire:navigate>{{ $title }}</a>
      @else
        {{ $title }}
      @endif
    </h3>
    <p class="text-xs text-zinc-500">
      {{ $listing->conditionLabel() }} · {{ $listing->edition->label() }} · {{ $listing->language->shortLabel() }}
    </p>
    <p class="font-display text-brand text-lg font-bold">{{ $listing->formattedPrice() }}</p>
    <p class="truncate text-xs text-zinc-500">
      @if ($listing->seller->ratingCount() > 0)
        <x-seller-rating :seller="$listing->seller" /> ·
      @endif
      {{ $listing->seller->username }}
    </p>
  </div>
</article>
