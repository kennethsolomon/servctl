<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\Site;
use App\Models\User;
use App\Policies\SitePolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SitePolicyTest extends TestCase
{
    use RefreshDatabase;

    private SitePolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new SitePolicy;
    }

    public function test_owner_can_view_site(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->view($user, $site));
    }

    public function test_non_owner_cannot_view_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->view($user, $site));
    }

    public function test_owner_can_update_site(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->update($user, $site));
    }

    public function test_non_owner_cannot_update_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->update($user, $site));
    }

    public function test_owner_can_delete_site(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $user->id]);

        $this->assertTrue($this->policy->delete($user, $site));
    }

    public function test_non_owner_cannot_delete_site(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $otherUser->id]);

        $this->assertFalse($this->policy->delete($user, $site));
    }
}
