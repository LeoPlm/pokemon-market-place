<?php

namespace App\Services;

use App\Models\User;
use RuntimeException;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Seul point de contact avec l'API Stripe Connect (comptes vendeurs, RG-02).
 * Le reste de l'application ne connaît que ces trois méthodes : dans les tests, cette classe est remplacée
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
