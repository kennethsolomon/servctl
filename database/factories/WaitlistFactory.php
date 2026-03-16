<?php

declare(strict_types=1);

namespace Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<\App\Models\Waitlist>
 */
final class WaitlistFactory extends Factory
{
    public function definition(): array
    {
        static $position = 0;
        $position++;

        return [
            'email' => $this->faker->unique()->safeEmail(),
            'name' => $this->faker->boolean(70) ? $this->faker->name() : null,
            'referral_token' => Str::random(12),
            'referred_by_id' => null,
            'position' => $position,
            'invited_at' => null,
        ];
    }

    public function invited(): static
    {
        return $this->state(fn (array $attributes) => [
            'invite_token' => Str::random(32),
            'invited_at' => now(),
        ]);
    }
}
