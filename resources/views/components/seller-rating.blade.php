{{--
  Note moyenne d'un vendeur (RG-29) : « ★ 4,8 », ou « ★ 4,8 (32 avis) » avec :count="true". Rien sans avis.
  Dans une liste, charger le vendeur avec withRating() pour éviter une requête par carte.
--}}
@props(['seller', 'count' => false])

@if ($label = $seller->ratingLabel())
  <span {{ $attributes }}><span aria-hidden="true">★</span><span class="sr-only">Note moyenne :</span>
    {{ $label }}@if ($count)
      ({{ $seller->ratingCount() }} avis)
    @endif
  </span>
@endif
