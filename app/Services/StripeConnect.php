<?php

namespace App\Services;

use App\Models\Checkout;
use App\Models\Listing;
use App\Models\Order;
use App\Models\User;
use Carbon\CarbonInterface;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Seul point de contact avec l'API Stripe : comptes vendeurs Connect (RG-02) et paiements Checkout (RG-19, RG-20).
 * Le reste de l'application ne connaît que ces méthodes : dans les tests, cette classe est remplacée
 * par une doublure ($this->mock(StripeConnect::class)), et aucun test n'appelle le vrai Stripe.
 *
 * API Accounts v2 (recommandée par Stripe depuis 2025), comptes avec tableau de bord « Express » :
 * Stripe héberge le formulaire d'inscription (identité, IBAN). Aucune donnée bancaire ni pièce d'identité
 * ne passe par notre site.
 */
class StripeConnect
{
    private ?StripeClient $client = null;

    /**
     * Crée le compte Stripe du vendeur et renvoie son identifiant (acct_…).
     *
     * @throws ApiErrorException
     */
    public function createAccount(User $user): string
    {
        $account = $this->client()->v2->core->accounts->create([
            'contact_email' => $user->email, // obligatoire avec la configuration « recipient »
            'display_name' => $user->username,
            // Tableau de bord Express pour le vendeur (ses virements, son IBAN)
            'dashboard' => 'express',
            // Les vendeurs sont des particuliers : Stripe ne demande pas de SIRET
            'identity' => [
                'country' => strtolower((string) config('services.stripe.connect_country')),
                'entity_type' => 'individual',
            ],
            // Frais Stripe et pertes (impayés, litiges bancaires) à la charge de la plateforme, qui encaisse
            'defaults' => [
                'responsibilities' => ['fees_collector' => 'application', 'losses_collector' => 'application'],
            ],
            // Séquestre (« separate charges and transfers ») : la plateforme encaisse l'acheteur, puis transfère
            // au vendeur à la confirmation de réception (RG-24). Le vendeur n'encaisse jamais lui-même : il est
            // seulement « recipient » (bénéficiaire) et doit pouvoir recevoir des transferts.
            'configuration' => [
                'recipient' => [
                    'capabilities' => ['stripe_balance' => ['stripe_transfers' => ['requested' => true]]],
                ],
            ],
            'metadata' => ['user_id' => (string) $user->id],
        ]);

        return $account->id;
    }

    /**
     * Lien d'inscription hébergé par Stripe, à usage unique et valable quelques minutes.
     * return_url : le vendeur a quitté le formulaire (terminé ou non). refresh_url : le lien a expiré.
     *
     * @throws ApiErrorException
     */
    public function onboardingUrl(string $accountId): string
    {
        return $this->client()->v2->core->accountLinks->create([
            'account' => $accountId,
            'use_case' => [
                'type' => 'account_onboarding',
                'account_onboarding' => [
                    'return_url' => route('seller.onboarding.return'),
                    'refresh_url' => route('seller.onboarding.refresh'),
                ],
            ],
        ])->url;
    }

    /**
     * Le compte peut-il recevoir l'argent de ses ventes ? La capacité « stripe_transfers » doit être active :
     * Stripe ne l'active qu'une fois l'identité vérifiée et l'IBAN renseigné.
     * L'état est toujours relu chez Stripe : jamais déduit de l'URL de retour, que n'importe qui peut ouvrir.
     *
     * @throws ApiErrorException
     */
    public function isActive(string $accountId): bool
    {
        // En v2, la configuration n'est renvoyée que si on la demande (include)
        $account = $this->client()->v2->core->accounts->retrieve($accountId, ['include' => ['configuration.recipient']]);

        $status = data_get($account->toArray(), 'configuration.recipient.capabilities.stripe_balance.stripe_transfers.status');

        return $status === 'active';
    }

    /**
     * Page de paiement Stripe Checkout d'une commande (tâche n° 21). Renvoie son identifiant (cs_…) et son adresse.
     *
     * Séquestre (« separate charges and transfers », RG-20 à RG-24) : le paiement est encaissé sur le compte
     * de la plateforme, sans destination. Le vendeur sera payé plus tard par un transfert, à la confirmation de
     * réception ; transfer_group relie ce futur transfert à ce paiement.
     * Les montants viennent du paiement figé en base (OrderPricing), jamais du navigateur. Le détail envoyé à
     * Stripe (cartes, port, protection) a pour somme exactement le total enregistré.
     *
     *
     * @return array{id: string, url: string}
     *
     * @throws ApiErrorException
     */
    public function createCheckoutSession(Checkout $checkout, CarbonInterface $expiresAt): array
    {
        $currency = (string) config('marketplace.checkout.currency');
        $line = fn (string $name, int $amount) => [
            'quantity' => 1,
            'price_data' => ['currency' => $currency, 'unit_amount' => $amount, 'product_data' => ['name' => $name]],
        ];

        $lineItems = $checkout->listings
            ->map(fn (Listing $listing) => $line($listing->card->title().' — '.$listing->conditionLabel(), $listing->price))
            ->push($line('Frais de port — '.$checkout->shipping_method->label(), $checkout->shipping_fee))
            ->push($line('Protection acheteur', $checkout->protection_fee))
            ->values()
            ->all();

        $metadata = ['checkout_id' => (string) $checkout->id];

        $session = $this->client()->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => $lineItems,
            'customer_email' => $checkout->buyer->email,
            'client_reference_id' => (string) $checkout->id,
            'metadata' => $metadata,
            'payment_intent_data' => [
                'transfer_group' => 'checkout_'.$checkout->id,
                'metadata' => $metadata,
            ],
            'locale' => 'fr',
            'expires_at' => $expiresAt->getTimestamp(),
            'success_url' => route('checkout.success', $checkout),
            'cancel_url' => route('checkout.cancel', $checkout),
        ], [
            // Un double envoi de la même requête (réseau instable) ne crée pas deux pages de paiement
            'idempotency_key' => 'checkout-'.$checkout->id,
        ]);

        return ['id' => $session->id, 'url' => (string) $session->url];
    }

    /**
     * Ferme une page de paiement pour qu'elle ne puisse plus être payée (l'acheteur a annulé).
     * Renvoie false si le paiement a déjà abouti : il ne faut alors surtout pas libérer les annonces.
     *
     * @throws ApiErrorException
     */
    public function expireCheckoutSession(string $sessionId): bool
    {
        $session = $this->client()->checkout->sessions->retrieve($sessionId);

        if ($session->status === 'open') {
            $session = $this->client()->checkout->sessions->expire($sessionId);
        }

        return $session->status === 'expired';
    }

    /**
     * Fin du séquestre côté vendeur (RG-24) : transfère au compte Stripe du vendeur le prix des cartes + le port
     * (RG-17), la plateforme garde les frais de protection. Renvoie l'identifiant du transfert (tr_…).
     *
     * source_transaction rattache le transfert au paiement de l'acheteur : Stripe l'exécute même si les fonds
     * ne sont pas encore disponibles sur le solde de la plateforme, et il ne peut pas dépasser ce paiement.
     * La clé d'idempotence empêche un double versement si l'action est relancée (deux clics, tâche rejouée).
     *
     * @throws ApiErrorException
     */
    public function transferToSeller(Order $order, User $seller): string
    {
        if ($seller->stripe_account_id === null || $order->stripe_payment_intent_id === null) {
            throw new RuntimeException("Commande {$order->id} : compte vendeur ou paiement Stripe inconnu.");
        }

        $paymentIntent = $this->client()->paymentIntents->retrieve($order->stripe_payment_intent_id);

        $transfer = $this->client()->transfers->create([
            'amount' => $order->sellerPayout(),
            'currency' => (string) config('marketplace.checkout.currency'),
            'destination' => $seller->stripe_account_id,
            'source_transaction' => $paymentIntent->latest_charge,
            'transfer_group' => $paymentIntent->transfer_group,
            'metadata' => ['order_id' => (string) $order->id],
        ], ['idempotency_key' => 'payout-order-'.$order->id]);

        return $transfer->id;
    }

    /**
     * Rembourse intégralement l'acheteur d'une commande, frais de protection compris (RG-21, RG-22, RG-26).
     * Renvoie l'identifiant du remboursement (re_…).
     *
     * @throws ApiErrorException
     */
    public function refundOrder(Order $order): string
    {
        if ($order->stripe_payment_intent_id === null) {
            throw new RuntimeException("Commande {$order->id} : paiement Stripe inconnu.");
        }

        return $this->refundPayment($order->stripe_payment_intent_id, 'refund-order-'.$order->id, ['order_id' => (string) $order->id]);
    }

    /**
     * Rembourse intégralement un paiement. Sert aussi pour un paiement arrivé après la libération de sa réservation
     * (les cartes ont pu être revendues) : l'acheteur ne doit pas payer pour rien.
     *
     * @param  array<string, string>  $metadata
     *
     * @throws ApiErrorException
     */
    public function refundPayment(string $paymentIntentId, string $idempotencyKey, array $metadata = []): string
    {
        $refund = $this->client()->refunds->create([
            'payment_intent' => $paymentIntentId,
            'reason' => 'requested_by_customer',
            'metadata' => $metadata,
        ], ['idempotency_key' => $idempotencyKey]);

        return $refund->id;
    }

    /**
     * Client créé au premier appel seulement : l'application démarre même sans clé Stripe (CI, démo hors ligne).
     */
    private function client(): StripeClient
    {
        $secret = config('services.stripe.secret');

        if (! is_string($secret) || $secret === '') {
            throw new RuntimeException('Clé Stripe absente : renseigner STRIPE_SECRET dans le .env.');
        }

        return $this->client ??= new StripeClient($secret);
    }
}
