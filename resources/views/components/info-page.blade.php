{{-- Page de texte (fonctionnement, FAQ, pages légales) : titre, chapô et contenu HTML simple mis en forme ici. --}}
@props(['title', 'description' => null, 'updated' => null])

<x-layouts.public :title="$title" :description="$description">
  <article
    class="[&_a]:text-brand mx-auto w-full max-w-3xl px-4 pb-16 pt-8 text-[15px] leading-relaxed text-zinc-700 sm:px-6 md:pt-10 [&_a]:font-semibold [&_a]:underline [&_h2]:mb-2 [&_h2]:mt-8 [&_h2]:text-xl [&_h2]:font-bold [&_h2]:text-zinc-900 [&_li]:mt-1 [&_p]:mt-3 [&_ul]:mt-3 [&_ul]:list-disc [&_ul]:pl-5">
    <h1 class="text-2xl font-bold text-zinc-900 sm:text-[32px] sm:leading-tight">{{ $title }}</h1>
    @if ($updated)
      <p class="text-sm text-zinc-500">Dernière mise à jour : {{ $updated }}</p>
    @endif
    {{ $slot }}
  </article>
</x-layouts.public>
