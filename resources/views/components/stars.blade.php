{{--
  Étoiles d'une note entière de 1 à 5 (avis). <x-stars :rating="4" />
  Pour une note moyenne, la maquette affiche « ★ 4,8 » : voir x-seller-rating.
--}}
@props(['rating'])

<span {{ $attributes->class('text-base leading-none tracking-wide') }} role="img"
  aria-label="Note : {{ $rating }} sur 5"><span class="text-highlight"
    aria-hidden="true">{{ str_repeat('★', $rating) }}</span><span class="text-zinc-300"
    aria-hidden="true">{{ str_repeat('★', 5 - $rating) }}</span></span>
