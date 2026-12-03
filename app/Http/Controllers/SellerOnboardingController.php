<?php

namespace App\Http\Controllers;

use App\Actions\Sellers\StartSellerOnboarding;
use App\Actions\Sellers\SyncSellerAccount;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Stripe\Exception\ApiErrorException;

/**
 * Les deux adresses où Stripe renvoie le vendeur après le formulaire d'inscription (tâche n° 20).
 * Elles ne font confiance à rien de ce qui arrive dans l'URL : l'état du compte est relu chez Stripe.
 */
class SellerOnboardingController extends Controller
{
    /**
     * return_url : le vendeur a quitté le formulaire Stripe, inscription terminée ou non.
     * N'importe qui peut ouvrir cette adresse à la main : c'est pourquoi on relit l'état chez Stripe.
     */
    public function returned(Request $request, SyncSellerAccount $sync): RedirectResponse
    {
        try {
            $active = $sync->handle($request->user());
        } catch (ApiErrorException) {
            return to_route('settings.seller')->with('error', 'Stripe est momentanément indisponible. Réessayez dans quelques minutes.');
        }

        // Pas encore actif : pas de message, la page affiche « Inscription à terminer » et relit Stripe à chaque
        // affichage (Stripe vérifie souvent l'identité quelques secondes après le formulaire)
        return $active
            ? to_route('settings.seller')->with('status', 'Votre compte vendeur est activé : vous pouvez publier une annonce.')
            : to_route('settings.seller');
    }

    /**
     * refresh_url : le lien d'inscription a expiré (il ne sert qu'une fois, quelques minutes).
     * On en génère un nouveau et on y renvoie le vendeur.
     */
    public function refresh(Request $request, StartSellerOnboarding $start): RedirectResponse
    {
        try {
            return redirect()->away($start->handle($request->user()));
        } catch (ApiErrorException) {
            return to_route('settings.seller')->with('error', 'Stripe est momentanément indisponible. Réessayez dans quelques minutes.');
        }
    }
}
