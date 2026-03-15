<?php

declare(strict_types=1);

namespace Database\Factories;

use App\Models\Database;
use App\Models\DatabaseUser;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Crypt;

/**
 * @extends Factory<DatabaseUser>
 */
final class DatabaseUserFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'database_id' => Database::factory(),
            'username' => 'user_'.fake()->unique()->word(),
            'password_encrypted' => Crypt::encryptString('secret-password'),
        ];
    }
}
