<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessStripeEvent;
use App\Models\StripeEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Webhook Stripe (tâche n° 22, RG-20) : POST /api/webhooks/stripe.
 * Seule source de vérité du paiement : jamais la redirection du navigateur.
 * 1. vérifie la signature (sinon n'importe qui pourrait nous envoyer un faux « paiement réussi ») ;
 * 2. enregistre l'événement une seule fois (Stripe renvoie un événement tant qu'il n'a pas eu de réponse) ;
 * 3. confie le traitement à la queue, pour répondre vite à Stripe.
 */
class StripeWebhookController extends Controller
{
    public function __invoke(Request $request): Response
    {
        try {
            // Recalcule le HMAC du contenu brut avec notre secret et le compare à l'en-tête Stripe-Signature.
            // Vérifie aussi l'horodatage (5 min de tolérance) : une vieille requête interceptée ne peut pas être rejouée.
            $event = Webhook::constructEvent(
                $request->getContent(),
                (string) $request->header('Stripe-Signature'),
                (string) config('services.stripe.webhook_secret'),
            );
        } catch (SignatureVerificationException|UnexpectedValueException) {
            // Signature fausse ou absente, ou contenu qui n'est pas du JSON
            return response('Signature invalide.', 400);
        }

        // Première réception seulement : un doublon est ignoré par la base (clé primaire = id de l'événement)
        if (StripeEvent::record($event->id, $event->type)) {
            ProcessStripeEvent::dispatch($event->id, $event->type, $event->data->object->toArray());
        }

        // Toujours une réponse 2xx, même pour un doublon : sinon Stripe réessaie pendant 3 jours
        return response()->noContent();
    }
}
