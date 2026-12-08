<?php

namespace App\Http\Controllers;

use App\Actions\Checkout\CancelCheckout;
use App\Models\Checkout;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * Retour depuis la page de paiement Stripe quand l'acheteur renonce (cancel_url, tâche n° 21).
 * La réussite d'un paiement, elle, n'est jamais déduite d'une adresse ouverte par le navigateur :
 * seul le webhook Stripe la valide (RG-20).
 */
class CheckoutController extends Controller
{
    public function cancel(Request $request, Checkout $checkout, CancelCheckout $cancel): RedirectResponse
    {
        Gate::authorize('view', $checkout);

        if ($checkout->isPending() && $cancel->handle($request->user(), $checkout)) {
            return to_route('cart')->with('status', 'Paiement annulé : vos cartes sont toujours dans votre panier.');
        }

        // Déjà payé, déjà annulé ou Stripe injoignable : la page de suivi du paiement dit où on en est
        return to_route('checkout.success', $checkout);
    }
}
