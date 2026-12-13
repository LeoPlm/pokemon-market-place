<?php

namespace App\Http\Resources\V1;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Le compte connecté (GET /api/v1/me) : ses propres informations, jamais celles d'un autre.
 *
 * @mixin User
 */
class UserResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'username' => $this->username,
            'email' => $this->email,
            'email_verified' => $this->hasVerifiedEmail(),
            'role' => $this->role->value,
            'suspended' => $this->isSuspended(),
            'seller_account_active' => (bool) $this->stripe_account_active,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
