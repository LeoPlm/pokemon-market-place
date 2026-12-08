# Paiement Stripe : du panier à la commande

Comment un achat est payé, et comment le tester en local. Les règles métier sont RG-14 à RG-24 (voir `AGENT.md`).

## Le parcours

```
Panier ──« Payer »──▶ StartCheckout ──▶ page Stripe Checkout ──▶ l'acheteur paie
   (tâche 21)         annonces réservées 30 min                       │
                      montants et adresse figés (table checkouts)     ▼
                                                     Stripe envoie un webhook signé
                                                     POST /api/webhooks/stripe
                                                                      │
                     StripeWebhookController : signature vérifiée,    │
                     événement enregistré une seule fois (stripe_events)
                                                                      ▼
                     ProcessStripeEvent (job en queue) ──▶ CompleteCheckout
                     la commande naît « payée », les annonces passent « vendues »,
                     emails à l'acheteur et au vendeur
```

**Le retour du navigateur sur notre site ne valide jamais un paiement** (RG-20) : n'importe qui peut ouvrir l'adresse de retour. Seul l'événement signé par Stripe fait foi.

## Pourquoi chaque précaution

| Précaution | Contre quoi |
|---|---|
| Signature HMAC vérifiée (`Stripe\Webhook::constructEvent`), 400 sinon | Un faux « paiement réussi » envoyé par un attaquant à notre URL publique |
| Horodatage dans la signature (tolérance 5 min) | Le rejeu d'une vieille requête interceptée |
| Route sans CSRF (groupe `api`) | Stripe ne peut pas avoir de jeton CSRF : la signature le remplace |
| Table `stripe_events`, id de l'événement en clé primaire | Stripe renvoie un événement tant qu'il n'a pas reçu de réponse 2xx (pendant 3 jours) : sans elle, deux commandes pour un paiement |
| Traitement dans un job (queue) | Répondre vite à Stripe (il abandonne au bout de quelques secondes et réessaie) |
| `CompleteCheckout` sous verrou, ne traite qu'un paiement `pending` | Deux événements différents pour le même paiement, ou une expiration qui arrive en même temps |

## Événements gérés

| Événement | Effet |
|---|---|
| `checkout.session.completed` (avec `payment_status = paid`) | Création de la commande (`CompleteCheckout`) |
| `checkout.session.expired` | Libération des annonces (`ReleaseCheckout`), avant même la tâche planifiée |
| `account.updated` | Relecture du compte vendeur chez Stripe (`SyncSellerAccount`, RG-02) |

Pas besoin de `payment_intent.payment_failed` : avec Checkout, une carte refusée n'arrête pas le paiement, l'acheteur réessaie sur la même page, qui finit par aboutir ou expirer. Les remboursements (`charge.refunded`) seront lancés par notre propre code (tâche n° 23), qui mettra la commande à jour au moment du remboursement.

## Tester en local avec la Stripe CLI

Stripe ne peut pas joindre `localhost`. La Stripe CLI, lancée dans un conteneur, reçoit les événements du compte de test et les fait suivre à l'application.

1. Dans le `.env`, renseigner les clés **de test** du tableau de bord Stripe (Développeurs → Clés API) : `STRIPE_KEY=pk_test_…` et `STRIPE_SECRET=sk_test_…`.
2. Lancer la CLI : `docker compose --profile stripe up -d`
3. Lire le secret de signature qu'elle affiche : `docker compose logs stripe` (ligne « Your webhook signing secret is whsec_… »). Le recopier dans `STRIPE_WEBHOOK_SECRET` du `.env`. Il reste le même d'un lancement à l'autre.
4. Redémarrer l'application pour qu'elle relise le `.env` : `docker compose restart app`
5. Acheter une carte d'un autre compte, payer avec la carte de test `4242 4242 4242 4242` (date future, CVC quelconque). La page de suivi passe toute seule à « Commande confirmée », et l'email arrive dans Mailpit (http://localhost:8025).

Simuler un événement sans passer par le navigateur : `docker compose exec stripe stripe trigger checkout.session.completed` (crée une session sans rapport avec nos paiements : l'application l'ignore, mais on voit la requête et la réponse 204 dans `docker compose logs stripe`).

En production, on déclare l'URL `https://<domaine>/api/webhooks/stripe` dans le tableau de bord Stripe (Développeurs → Webhooks) avec les trois événements ci-dessus, et on met son secret `whsec_…` dans le `.env` du serveur.
