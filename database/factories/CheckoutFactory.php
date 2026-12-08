<?php

namespace Database\Factories;

use App\Enums\CheckoutStatus;
use App\Enums\ShippingMethod;
use App\Models\Checkout;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Par défaut : un paiement en cours, sans annonce rattachée (les tests réservent leurs annonces eux-mêmes).
 *
 * @extends Factory<Checkout>
 */
class CheckoutFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $subtotal = fake()->numberBetween(100, 9_000);
        $protection = 70 + intdiv($subtotal * 500 + 5_000, 10_000);

        return [
            'buyer_id' => User::factory(),
            'status' => CheckoutStatus::Pending,
            'stripe_checkout_session_id' => 'cs_test_'.fake()->unique()->regexify('[A-Za-z0-9]{24}'),
            'stripe_checkout_url' => 'https://checkout.stripe.com/c/pay/test',
            'subtotal' => $subtotal,
            'shipping_method' => ShippingMethod::TrackedLetter,
            'shipping_fee' => 200,
            'protection_fee' => $protection,
            'total' => $subtotal + 200 + $protection,
            'shipping_first_name' => fake()->firstName(),
            'shipping_last_name' => fake()->lastName(),
            'shipping_address' => fake()->streetAddress(),
            'shipping_postal_code' => '75002',
            'shipping_city' => 'Paris',
            'shipping_country' => 'FR',
            'expires_at' => now()->addMinutes(30),
        ];
    }

    /**
     * Réservation dépassée : le délai de 30 minutes est écoulé.
     */
    public function expiredReservation(): static
    {
        return $this->state(fn (array $attributes) => ['expires_at' => now()->subHour()]);
    }

    public function paid(): static
    {
        return $this->state(fn (array $attributes) => ['status' => CheckoutStatus::Paid]);
    }
}
