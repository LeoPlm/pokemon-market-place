@php
  $orders = config('marketplace.orders');
  $questions = [
      'Acheter' => [
          'Quand le vendeur reçoit-il mon argent ?' => "Seulement quand vous confirmez la réception, ou {$orders['auto_confirm_days']} jours après l'expédition si vous ne signalez rien. D'ici là, l'argent est conservé par la plateforme.",
          'Ma carte n\'est pas arrivée ou n\'est pas conforme, que faire ?' => "Ne confirmez pas la réception : ouvrez un litige depuis la page de la commande, dans les {$orders['auto_confirm_days']} jours qui suivent l'expédition. L'argent reste bloqué et un modérateur tranche.",
          'Puis-je annuler ma commande ?' => "Non, pas après le paiement. Si le vendeur n'expédie pas sous {$orders['shipping_deadline_days']} jours, la commande est annulée et remboursée intégralement.",
          'Puis-je acheter plusieurs cartes à la fois ?' =>
              "Oui. Les cartes d'un même vendeur sont regroupées dans une seule commande, avec un seul envoi. Pour plusieurs vendeurs, chaque vendeur donne lieu à un paiement.",
          'Dans quels pays livrez-vous ?' => implode(', ', config('marketplace.checkout.shipping_countries')) . '.',
      ],
      'Vendre' => [
          'Combien coûte une vente ?' =>
              'Rien : vous touchez la totalité du prix et des frais de port. La plateforme est rémunérée par les frais de protection payés par l\'acheteur.',
          'Pourquoi activer un compte Stripe ?' =>
              'Stripe vérifie votre identité et verse l\'argent sur votre compte bancaire. Vos coordonnées bancaires ne passent jamais par notre site.',
          'Quelles cartes puis-je vendre ?' =>
              'Les cartes de 1ʳᵉ génération présentes dans le catalogue : Set de Base, Jungle, Fossile, Set de Base 2, Team Rocket, Gym Heroes, Gym Challenge et les promos Wizards.',
          'Puis-je modifier mon annonce ?' =>
              'Oui, tant qu\'elle n\'est ni réservée ni vendue. Vous pouvez aussi la retirer puis la remettre en vente.',
      ],
      'Mon compte' => [
          'Pourquoi vérifier mon adresse email ?' =>
              'C\'est obligatoire pour acheter, vendre, commenter et écrire un message. Cela limite les faux comptes.',
          'Comment supprimer mon compte ?' =>
              'Dans vos paramètres, une fois vos commandes en cours terminées. Vos données personnelles sont effacées ; l\'historique des commandes est conservé, sans lien avec votre identité de compte.',
          'Comment signaler une annonce ou un commentaire ?' =>
              'Avec le lien « Signaler » à côté du contenu. Un modérateur l\'examine.',
      ],
  ];
@endphp
<x-info-page title="Questions fréquentes"
  description="Paiement, livraison, litiges, vente et compte : les réponses aux questions les plus fréquentes.">
  @foreach ($questions as $theme => $items)
    <h2>{{ $theme }}</h2>
    <div class="mt-3 divide-y divide-zinc-200 rounded-lg border border-zinc-200">
      @foreach ($items as $question => $answer)
        <details class="group px-4 py-3">
          <summary class="cursor-pointer font-semibold text-zinc-900">{{ $question }}</summary>
          <p>{{ $answer }}</p>
        </details>
      @endforeach
    </div>
  @endforeach

  <p>Vous n'avez pas trouvé ? <a href="{{ route('contact') }}">Contactez le SAV</a>.</p>
</x-info-page>
