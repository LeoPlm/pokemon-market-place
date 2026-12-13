@use('App\Support\Money')
<x-info-page title="Conditions générales de vente" updated="13 décembre 2026"
  description="Prix, frais, paiement, livraison, litiges et remboursements sur la plateforme.">
  <p>Les paiements de ce <strong>projet étudiant</strong> sont effectués en <strong>mode test</strong> : aucune somme
    réelle n'est échangée.</p>

  <h2>1. Parties au contrat</h2>
  <p>Le contrat de vente est conclu entre l'acheteur et le vendeur, tous deux particuliers. La plateforme encaisse le
    paiement, le conserve, puis le reverse. Entre particuliers, le droit de rétractation de 14 jours ne s'applique pas.
  </p>

  <h2>2. Prix et frais</h2>
  <ul>
    <li>Le vendeur fixe librement son prix, entre 1 € et 10 000 €.</li>
    <li>L'acheteur paie, en plus du prix, des frais de protection de
      {{ Money::format(config('marketplace.fees.protection_fixed')) }} +
      {{ Illuminate\Support\Number::format(config('marketplace.fees.protection_rate') / 100, locale: 'fr') }} % du prix
      des cartes, et des frais de port forfaitaires :
      {{ Money::format(config('marketplace.shipping.rates.tracked_letter')) }} en lettre suivie ou
      {{ Money::format(config('marketplace.shipping.rates.insured_parcel')) }} en colis suivi assuré.</li>
    <li>Le total est affiché avant le paiement et ne change plus ensuite.</li>
  </ul>

  <h2>3. Paiement</h2>
  <p>Le paiement est traité par Stripe ; la plateforme n'a jamais accès au numéro de carte bancaire. Les fonds sont
    conservés jusqu'à la confirmation de la réception.</p>

  <h2>4. Expédition et réception</h2>
  <ul>
    <li>Le vendeur expédie sous {{ config('marketplace.orders.shipping_deadline_days') }} jours avec un numéro de
      suivi. Passé ce délai, la commande est annulée et l'acheteur intégralement remboursé.</li>
    <li>L'acheteur confirme la réception. Sans action de sa part, elle est confirmée automatiquement
      {{ config('marketplace.orders.auto_confirm_days') }} jours après l'expédition.</li>
    <li>Le vendeur reçoit alors le prix des cartes et les frais de port.</li>
  </ul>

  <h2>5. Annulation</h2>
  <p>Le vendeur peut annuler avant l'expédition : l'acheteur est intégralement remboursé. L'acheteur ne peut pas annuler
    après le paiement.</p>

  <h2>6. Litiges</h2>
  <p>Entre l'expédition et la confirmation de réception, l'acheteur peut ouvrir un litige si la carte n'est pas reçue ou
    n'est pas conforme. Les fonds restent bloqués. Un modérateur décide soit de rembourser intégralement l'acheteur,
    frais de protection compris, soit de verser les fonds au vendeur.</p>

  <h2>7. Réclamations</h2>
  <p>Le SAV répond via le <a href="{{ route('contact') }}">formulaire de contact</a> ou à l'adresse
    {{ config('marketplace.support.email') }}.</p>
</x-info-page>
