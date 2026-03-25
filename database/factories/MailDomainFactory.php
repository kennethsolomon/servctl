<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Enums\MailMode;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<MailDomain>
 */
final class MailDomainFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'server_id' => Server::factory(),
            'user_id' => User::factory(),
            'domain' => fake()->unique()->domainName(),
            'status' => 'pending',
            'dns_verified' => false,
            'mail_mode' => MailMode::None,
        ];
    }
}
