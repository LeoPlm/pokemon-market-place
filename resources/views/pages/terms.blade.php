<x-info-page title="Conditions générales d'utilisation" updated="13 décembre 2026"
  description="Règles d'utilisation de la plateforme : comptes, annonces, contenus et modération.">
  <p>{{ config('app.name') }} est un <strong>projet étudiant</strong>. Les paiements fonctionnent en
    <strong>mode test</strong> : aucune somme réelle n'est débitée ni versée.
  </p>

  <h2>1. Objet</h2>
  <p>Ces conditions encadrent l'utilisation du site, qui met en relation des particuliers pour l'achat et la vente de
    cartes Pokémon d'occasion. La plateforme n'est ni vendeuse ni propriétaire des cartes.</p>

  <h2>2. Compte</h2>
  <ul>
    <li>Le pseudo est public et unique. Les informations fournies doivent être exactes.</li>
    <li>Une adresse email vérifiée est nécessaire pour acheter, vendre, commenter ou écrire un message.</li>
    <li>Vous êtes responsable de la confidentialité de votre mot de passe.</li>
  </ul>

  <h2>3. Annonces</h2>
  <ul>
    <li>Une annonce correspond à un exemplaire physique que vous possédez et pouvez expédier.</li>
    <li>L'état, l'édition, la langue et les photos doivent décrire fidèlement la carte vendue.</li>
    <li>Les contrefaçons et reproductions sont interdites, même signalées comme telles.</li>
  </ul>

  <h2>4. Commentaires, avis et messages</h2>
  <p>Les propos injurieux, haineux, trompeurs ou publicitaires sont interdits, tout comme le fait d'inviter à payer en
    dehors de la plateforme.</p>

  <h2>5. Modération</h2>
  <p>Les annonces sont publiées immédiatement, puis contrôlées. Un contenu signalé
    plus de {{ config('marketplace.reports.auto_hide_above') }} fois est masqué en attendant l'avis d'un modérateur.
    L'auteur d'un contenu masqué reçoit le motif. En cas d'abus, le compte peut être suspendu : il garde l'accès à ses
    commandes en cours. Une décision peut être contestée auprès du <a href="{{ route('contact') }}">SAV</a>.</p>

  <h2>6. Fin du compte</h2>
  <p>Vous pouvez supprimer votre compte à tout moment, sauf si une commande est en cours.</p>

  <p>Les ventes sont régies par les <a href="{{ route('legal.sales') }}">conditions générales de vente</a>.</p>
</x-info-page>
