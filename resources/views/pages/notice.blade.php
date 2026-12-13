<x-info-page title="Mentions légales" updated="13 décembre 2026"
  description="Éditeur, hébergeur et propriété intellectuelle du site.">
  <h2>Éditeur</h2>
  <p>{{ config('marketplace.legal.editor') }}. Site réalisé dans le cadre d'un projet annuel d'études, sans activité
    commerciale. Contact : {{ config('marketplace.support.email') }} ou le
    <a href="{{ route('contact') }}">formulaire de contact</a>.
  </p>

  <h2>Hébergement</h2>
  <p>{{ config('marketplace.legal.host') }}.</p>

  <h2>Propriété intellectuelle</h2>
  <p>Pokémon et les noms, illustrations et logos des cartes sont la propriété de leurs ayants droit (Nintendo, Creatures
    Inc., GAME FREAK inc., The Pokémon Company). Ce site n'est ni affilié à ces sociétés, ni approuvé par elles. Les
    données et images du catalogue proviennent de l'API ouverte TCGdex.</p>

  <h2>Contenu des membres</h2>
  <p>Les annonces, photos, avis et commentaires sont publiés sous la responsabilité de leurs auteurs. Chaque annonce et
    chaque commentaire peut être signalé.</p>

  <p>Voir aussi la page <a href="{{ route('legal.privacy') }}">Confidentialité</a>.</p>
</x-info-page>
