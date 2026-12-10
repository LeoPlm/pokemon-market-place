<?php

namespace App\Http\Resources\V1;

use App\Enums\OrderStatus;
use App\Models\Order;
use App\Models\User;
use App\Support\Money;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Commande (API v1), vue par son acheteur ou son vendeur (OrderPolicy::view).
 * Montants figés à l'achat (RG-16), en centimes. L'adresse de livraison n'est donnée qu'aux deux parties.
 *
 * @mixin Order
 */
class OrderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User|null $user */
        $user = $request->user();
        $seller = $this->seller();

        return [
            'id' => $this->id,
            'role' => $user && $this->buyer_id === $user->id ? 'buyer' : 'seller',
            'status' => ['value' => $this->status->value, 'label' => $this->status->label()],
            'amounts' => [
                'subtotal' => $this->subtotal,
                'shipping_fee' => $this->shipping_fee,
                'protection_fee' => $this->protection_fee,
                'total' => $this->total,
                'total_formatted' => Money::format($this->total),
                'seller_payout' => $this->sellerPayout(),
            ],
            'buyer' => ['username' => $this->buyer->username],
            'seller' => $seller ? ['username' => $seller->username] : null,
            'tracking_number' => $this->tracking_number,
            'shipping_address' => [
                'first_name' => $this->shipping_first_name,
                'last_name' => $this->shipping_last_name,
                'address' => $this->shipping_address,
                'postal_code' => $this->shipping_postal_code,
                'city' => $this->shipping_city,
                'country' => $this->shipping_country,
            ],
            'listings' => ListingResource::collection($this->whenLoaded('listings')),
            'paid_at' => $this->paid_at->toIso8601String(),
            'shipped_at' => $this->shipped_at?->toIso8601String(),
            'received_at' => $this->received_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            'shipping_deadline' => $this->status === OrderStatus::Paid ? $this->shippingDeadline()->toIso8601String() : null,
            'auto_confirm_at' => $this->autoConfirmDate()?->toIso8601String(),
            'url' => route('orders.show', $this->resource),
        ];
    }
}
