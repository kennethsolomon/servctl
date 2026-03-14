<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SourceProvider>
 */
final class SourceProviderFactory extends Factory
{
    protected $model = SourceProvider::class;

    /** @return array<string, mixed> */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'github',
            'provider_user_id' => (string) fake()->unique()->randomNumber(8),
            'name' => fake()->name(),
            'nickname' => fake()->userName(),
            'token' => fake()->sha256(),
            'refresh_token' => null,
            'expires_at' => null,
        ];
    }
}
