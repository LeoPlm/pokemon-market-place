{{--
  Accueil : bandeau de la maquette « 01 Accueil ».
  La page complète (recherche, extensions, dernières annonces, « Comment ça marche ») est la tâche n° 27.
--}}
<x-layouts.public>
  <section class="bg-brand-soft">
    <div class="max-w-page mx-auto flex w-full flex-col items-center gap-6 px-4 py-20 text-center sm:px-6">
      <h1 class="text-3xl font-bold text-zinc-900 sm:text-5xl">Achetez et vendez vos cartes Pokémon 1ʳᵉ génération</h1>
      <p class="max-w-2xl text-lg text-zinc-500">
        Paiement sécurisé : votre argent est bloqué jusqu'à la réception de la carte.
      </p>
      <form action="{{ route('search') }}" method="GET" role="search" class="flex w-full max-w-xl gap-3">
        <label for="hero-search" class="sr-only">Rechercher une carte</label>
        <flux:input id="hero-search" name="q" type="search" placeholder="Dracaufeu, Set de Base, Team Rocket…"
          class="flex-1" />
        <flux:button type="submit" variant="primary">Rechercher</flux:button>
      </form>

      {{-- Même règle que le header : un visiteur est invité à se connecter, un acheteur va activer son compte vendeur --}}
      @if (auth()->guest() || auth()->user()->canTrade())
        @php($sellRoute = auth()->check() && auth()->user()->cannot('create', App\Models\Listing::class) ? 'settings.seller' : 'listings.create')
        <flux:button :href="route($sellRoute)" wire:navigate>Vendre une carte</flux:button>
      @endif
    </div>
  </section>
</x-layouts.public>
