<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Resources\V1\ListingResource;
use App\Models\Listing;
use App\Queries\ListingSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Gate;

/**
 * Annonces en lecture (US-02, US-03). Publiques, visiteurs compris.
 */
class ListingController extends ApiController
{
    /**
     * GET /api/v1/listings : annonces disponibles, avec les mêmes filtres et tris que la page de recherche.
     * Toutes les valeurs passent par ListingSearch, qui ne garde que celles de ses listes blanches.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $search = new ListingSearch(
            text: $request->string('q')->toString(),
            sets: $this->list($request, 'sets'),
            rarities: $this->list($request, 'rarities'),
            conditions: $this->list($request, 'conditions'),
            editions: $this->list($request, 'editions'),
            languages: $this->list($request, 'languages'),
            minPrice: $request->string('min_price')->toString(),
            maxPrice: $request->string('max_price')->toString(),
            gradedOnly: $request->boolean('graded'),
            sort: $request->string('sort', 'recent')->toString(),
        );

        $listings = $search->query()->paginate($this->perPage($request))->withQueryString();

        return ListingResource::collection($listings);
    }

    /**
     * GET /api/v1/listings/{id} : une annonce masquée ou retirée n'est visible que de son vendeur et de l'équipe
     * (ListingPolicy::view) ; pour les autres, elle n'existe pas (404, sans révéler qu'elle existe).
     */
    public function show(Request $request, Listing $listing): ListingResource
    {
        abort_unless(Gate::forUser($request->user('sanctum'))->allows('view', $listing), 404);

        return new ListingResource($listing->load(['card.set', 'seller', 'photos']));
    }

    /**
     * Filtre multiple : accepte « ?conditions[]=a&conditions[]=b » comme « ?conditions=a,b ».
     *
     * @return array<int, mixed>
     */
    private function list(Request $request, string $key): array
    {
        $value = $request->query($key);

        return match (true) {
            is_array($value) => array_values($value),
            is_string($value) && $value !== '' => explode(',', $value),
            default => [],
        };
    }
}
