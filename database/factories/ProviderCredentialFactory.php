<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/**
 * @extends Factory<ProviderCredential>
 */
final class ProviderCredentialFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString(fake()->sha256()),
            'label' => fake()->words(2, true),
        ];
    }
}
