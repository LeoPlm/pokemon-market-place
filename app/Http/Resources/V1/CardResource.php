<?php

namespace App\Http\Resources\V1;

use App\Models\Card;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Carte de référence du catalogue (API v1).
 *
 * @mixin Card
 */
class CardResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'name_fr' => $this->name_fr,
            'number' => $this->number,
            'rarity' => ['value' => $this->rarity?->value, 'label' => $this->rarity?->label()],
            'image' => $this->image,
            'set' => new SetResource($this->whenLoaded('set')),
            'available_listings_count' => $this->whenCounted('listings'),
            'url' => $this->whenLoaded('set', fn () => $this->url()),
        ];
    }
}
