{{--
  Barre de recherche du header. Un simple formulaire GET : il fonctionne sans JavaScript, et l'adresse
  obtenue (/recherche?q=dracaufeu) se partage ou se met en favori.
  $id : identifiant unique du champ (la barre apparaît deux fois dans la page : desktop et mobile).
--}}
<form action="{{ route('search') }}" method="GET" role="search">
  <label for="{{ $id }}" class="sr-only">Rechercher une carte, une extension</label>
  <input id="{{ $id }}" type="search" name="q" value="{{ is_string(request('q')) ? request('q') : '' }}"
    placeholder="Rechercher une carte, une extension…" maxlength="100"
    class="focus:outline-brand h-10 w-full rounded-full border-0 bg-zinc-100 px-4 text-sm text-zinc-900 placeholder:text-zinc-500 focus:outline-2">
</form>
