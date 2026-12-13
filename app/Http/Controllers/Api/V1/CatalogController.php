<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\CardRarity;
use App\Enums\ListingStatus;
use App\Http\Resources\V1\CardResource;
use App\Http\Resources\V1\SetResource;
use App\Models\Card;
use App\Models\Set;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Catalogue de référence en lecture seule (US-01) : extensions et cartes. Public, visiteurs compris.
 */
class CatalogController extends ApiController
{
    /**
     * GET /api/v1/sets : les extensions Gen 1, par date de sortie.
     */
    public function sets(): AnonymousResourceCollection
    {
        return SetResource::collection(Set::query()->withCount('cards')->orderBy('released_at')->get());
    }

    /**
     * GET /api/v1/sets/{slug}
     */
    public function set(Set $set): SetResource
    {
        return new SetResource($set->loadCount('cards'));
    }

    /**
     * GET /api/v1/cards?q=&set=&rarity= : recherche dans le catalogue, paginée.
     * Le texte passe par Card::scopeSearch (paramètres liés) ; la rareté par une liste blanche (l'enum).
     */
    public function cards(Request $request): AnonymousResourceCollection
    {
        $query = Card::query()
            ->with('set')
            ->withCount(['listings' => fn ($listings) => $listings->where('status', ListingStatus::Available)]);

        if (($text = trim($request->string('q')->toString())) !== '') {
            $query->search($text);
        }

        if (($slug = $request->string('set')->toString()) !== '') {
            $query->whereHas('set', fn ($set) => $set->where('slug', $slug));
        }

        if ($rarity = CardRarity::tryFrom($request->string('rarity')->toString())) {
            $query->where('rarity', $rarity);
        }

        $cards = $query->orderBy('set_id')->orderByRaw('CAST(number AS UNSIGNED)')->orderBy('id')
            ->paginate($this->perPage($request))
            ->withQueryString();

        return CardResource::collection($cards);
    }

    /**
     * GET /api/v1/cards/{id}
     */
    public function card(Card $card): CardResource
    {
        return new CardResource($card->load('set')->loadCount([
            'listings' => fn ($listings) => $listings->where('status', ListingStatus::Available),
        ]));
    }
}
