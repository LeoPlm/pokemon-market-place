<?php

namespace App\Http\Resources\V1;

use App\Models\Listing;
use App\Models\ListingPhoto;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Annonce (API v1) : un exemplaire physique mis en vente (RG-04).
 * Le vendeur n'est exposé que par son pseudo : ni email, ni nom, ni adresse.
 * Les montants sont en centimes (RG-09), avec leur version lisible dans *_formatted.
 *
 * @mixin Listing
 */
class ListingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'price' => $this->price,
            'price_formatted' => $this->formattedPrice(),
            'condition' => $this->is_graded ? null : ['value' => $this->card_condition?->value, 'label' => $this->card_condition?->label()],
            'edition' => ['value' => $this->edition->value, 'label' => $this->edition->label()],
            'language' => ['value' => $this->language->value, 'label' => $this->language->label()],
            'graded' => $this->is_graded,
            'grading' => $this->is_graded ? [
                'company' => $this->grading_company?->value,
                'grade' => (float) $this->grade,
                'label' => $this->conditionLabel(),
            ] : null,
            'shipping_method' => ['value' => $this->shipping_method->value, 'label' => $this->shipping_method->label()],
            'description' => $this->description,
            'card' => new CardResource($this->whenLoaded('card')),
            'seller' => $this->whenLoaded('seller', fn () => ['username' => $this->seller->username]),
            'photos' => $this->whenLoaded('photos', fn () => $this->photos->map(fn (ListingPhoto $photo) => [
                'position' => $photo->position,
                'url' => $photo->url(),
                'thumbnail_url' => $photo->thumbnailUrl(),
            ])),
            'url' => $this->relationLoaded('card') ? $this->url() : null,
            'published_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
