<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Database;
use App\Models\User;
use App\Policies\DatabasePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class DatabasePolicyTest extends TestCase
{
    use RefreshDatabase;

    private DatabasePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new DatabasePolicy;
    }

    public function test_owner_can_view_database(): void
    {
        $user = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->view($user, $database));
    }

    public function test_non_owner_cannot_view_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->view($user, $database));
    }

    public function test_owner_can_update_database(): void
    {
        $user = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->update($user, $database));
    }

    public function test_non_owner_cannot_update_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->update($user, $database));
    }

    public function test_owner_can_delete_database(): void
    {
        $user = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->delete($user, $database));
    }

    public function test_non_owner_cannot_delete_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $database = Database::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->delete($user, $database));
    }
}
