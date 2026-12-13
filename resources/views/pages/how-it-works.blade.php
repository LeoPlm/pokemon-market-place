@use('App\Support\Money')
<x-info-page title="Comment ça marche"
  description="Acheter et vendre des cartes Pokémon entre particuliers : les étapes, les frais et le paiement bloqué jusqu'à la réception.">
  <p>{{ config('app.name') }} met en relation des particuliers qui achètent et vendent des cartes Pokémon de 1ʳᵉ
    génération. L'argent de l'acheteur reste bloqué jusqu'à ce que la carte soit reçue.</p>

  <h2>Acheter une carte</h2>
  <ul>
    <li><strong>Trouvez la carte</strong> avec les filtres : extension, rareté, état, édition, langue, prix.</li>
    <li><strong>Payez en ligne</strong> par carte bancaire. Les annonces vous sont réservées
      {{ config('marketplace.checkout.reservation_minutes') }} minutes pendant le paiement.</li>
    <li><strong>Suivez l'envoi</strong> : le vendeur a {{ config('marketplace.orders.shipping_deadline_days') }} jours
      pour expédier, sinon la commande est annulée et vous êtes intégralement remboursé.</li>
    <li><strong>Confirmez la réception</strong>, puis notez le vendeur. Un problème ? Ouvrez un litige avant de
      confirmer : l'argent reste bloqué jusqu'à la décision d'un modérateur.</li>
  </ul>

  <h2>Vendre une carte</h2>
  <ul>
    <li><strong>Activez votre compte vendeur</strong> auprès de Stripe, notre prestataire de paiement.</li>
    <li><strong>Créez l'annonce</strong> : carte du catalogue, état, édition, langue, prix et 2 à 8 photos. Elle est
      visible aussitôt.</li>
    <li><strong>Expédiez sous {{ config('marketplace.orders.shipping_deadline_days') }} jours</strong> et saisissez le
      numéro de suivi.</li>
    <li><strong>Recevez votre argent</strong> dès que l'acheteur confirme la réception, ou automatiquement
      {{ config('marketplace.orders.auto_confirm_days') }} jours après l'expédition.</li>
  </ul>

  <h2>Combien ça coûte ?</h2>
  <ul>
    <li><strong>Vendeur : rien.</strong> Vous touchez 100 % de votre prix, plus les frais de port.</li>
    <li><strong>Acheteur : des frais de protection</strong> de
      {{ Money::format(config('marketplace.fees.protection_fixed')) }} +
      {{ Illuminate\Support\Number::format(config('marketplace.fees.protection_rate') / 100, locale: 'fr') }} % du prix
      des cartes, par commande.</li>
    <li><strong>Frais de port</strong>, une fois par commande : lettre suivie
      {{ Money::format(config('marketplace.shipping.rates.tracked_letter')) }}, colis suivi assuré
      {{ Money::format(config('marketplace.shipping.rates.insured_parcel')) }}. Le colis assuré est obligatoire
      au-delà de {{ Money::format(config('marketplace.shipping.insured_threshold')) }} de cartes.</li>
  </ul>

  <p>Une autre question ? Consultez la <a href="{{ route('faq') }}">FAQ</a> ou
    <a href="{{ route('contact') }}">contactez le SAV</a>.
  </p>
</x-info-page>
