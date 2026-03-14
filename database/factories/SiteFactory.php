<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Site>
 */
final class SiteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'user_id' => User::factory(),
            'domain' => fake()->unique()->domainName(),
            'type' => 'laravel',
            'php_version' => '8.4',
            'web_root' => '/public',
            'status' => 'pending',
            'branch' => 'main',
        ];
    }
}
