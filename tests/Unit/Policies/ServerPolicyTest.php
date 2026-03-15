<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Server;
use App\Models\User;
use App\Policies\ServerPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ServerPolicyTest extends TestCase
{
    use RefreshDatabase;

    private ServerPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ServerPolicy;
    }

    public function test_owner_can_view_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->view($user, $server));
    }

    public function test_non_owner_cannot_view_server(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->view($user, $server));
    }

    public function test_owner_can_update_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->update($user, $server));
    }

    public function test_non_owner_cannot_update_server(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->update($user, $server));
    }

    public function test_owner_can_delete_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->delete($user, $server));
    }

    public function test_non_owner_cannot_delete_server(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->delete($user, $server));
    }
}
