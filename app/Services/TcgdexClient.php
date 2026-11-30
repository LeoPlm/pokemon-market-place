<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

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
    public function set(string $setId): array
    {
        return $this->request()->get("sets/{$setId}")->throw()->json();
    }

    /**
     * Le détail d'une carte, dont sa rareté et ses variantes
     *
     * @return array<string, mixed>
     */
    public function card(string $cardId): array
    {
        return $this->request()->get("cards/{$cardId}")->throw()->json();
    }

    /**
     * Réglage communs à toutes les requêtes
     */
    private function request(): PendingRequest
    {
        return Http::baseUrl(config('services.tcgdex.url'))
            ->acceptJson()
            ->timeout((int) config('services.tcgdex.timeout'))
            ->retry(3, 500);
    }
}
