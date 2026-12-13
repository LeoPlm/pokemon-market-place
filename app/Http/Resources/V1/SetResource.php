<?php

namespace App\Http\Resources\V1;

use App\Models\Set;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Extension du catalogue (API v1).
 *
 * @mixin Set
 */
class SetResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'slug' => $this->slug,
            'name' => $this->name,
            'name_fr' => $this->name_fr,
            'released_at' => $this->released_at?->toDateString(),
            'logo' => $this->logo,
            'cards_count' => $this->whenCounted('cards'),
            'url' => $this->url(),
        ];
    }
}
