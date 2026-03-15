<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\SourceProvider;
use App\Models\User;
use App\Policies\SourceProviderPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SourceProviderPolicyTest extends TestCase
{
    use RefreshDatabase;

    private SourceProviderPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new SourceProviderPolicy;
    }

    public function test_owner_can_view_source_provider(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->view($user, $provider));
    }

    public function test_non_owner_cannot_view_source_provider(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->view($user, $provider));
    }

    public function test_owner_can_delete_source_provider(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->delete($user, $provider));
    }

    public function test_non_owner_cannot_delete_source_provider(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->delete($user, $provider));
    }
}
