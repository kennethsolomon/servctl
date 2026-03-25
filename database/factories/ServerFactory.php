<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Server>
 */
final class ServerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true).'-server',
            'ip' => fake()->ipv4(),
            'ssh_port' => 22,
            'ssh_user' => 'root',
            'status' => 'pending',
            'os' => 'ubuntu-22.04',
            'type' => 'app',
        ];
    }

    public function digitalocean(): static
    {
        return $this->state(fn (): array => [
            'provider' => 'digitalocean',
            'provider_id' => (string) fake()->randomNumber(9),
            'region' => 'nyc3',
            'status' => 'active',
        ]);
    }

    public function vultr(): static
    {
        return $this->state(fn (): array => [
            'provider' => 'vultr',
            'provider_id' => fake()->uuid(),
            'region' => 'ewr',
            'status' => 'active',
        ]);
    }

    public function hetzner(): static
    {
        return $this->state(fn (): array => [
            'provider' => 'hetzner',
            'provider_id' => (string) fake()->randomNumber(8),
            'region' => 'fsn1',
            'status' => 'active',
        ]);
    }
}
