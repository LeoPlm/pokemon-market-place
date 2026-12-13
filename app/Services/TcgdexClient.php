<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client de l'API publique TCGdex : la seule classe qui sait parler à l'API du catalogue
 */
class TcgdexClient
{
    /**
     * Une extension et la liste courte de ses cartes (id, numéro, nom, image)
     *
     * @return array<string, mixed>
     */
    public function set(string $setId, string $language = 'en'): array
    {
        return $this->request()->get("{$language}/sets/{$setId}")->throw()->json();
    }

    /**
     * Comme set(), mais renvoie null si l'extension n'existe pas dans cette langue (erreur 404) :
     * TCGdex n'a pas toutes les extensions en français (Base Set 2, Gym Heroes, Gym Challenge).
     *
     * @return array<string, mixed>|null
     */
    public function findSet(string $setId, string $language): ?array
    {
        $response = $this->request()->get("{$language}/sets/{$setId}");

        return $response->notFound() ? null : $response->throw()->json();
    }

    /**
     * Le détail d'une carte, dont sa rareté et ses variantes
     *
     * @return array<string, mixed>
     */
    public function card(string $cardId, string $language = 'en'): array
    {
        return $this->request()->get("{$language}/cards/{$cardId}")->throw()->json();
    }

    /**
     * Réglage communs à toutes les requêtes
     */
    private function request(): PendingRequest
    {
        return Http::baseUrl(config('services.tcgdex.url'))
            ->acceptJson()
            ->timeout((int) config('services.tcgdex.timeout'))
            // On ne réessaie que les pannes (serveur indisponible, erreur 5xx) : une 404 est une vraie réponse.
            // throw: false laisse chaque méthode décider quoi faire de la réponse.
            ->retry(3, 500, fn (Throwable $e) => ! $e instanceof RequestException || $e->response->serverError(), throw: false);
    }
}
