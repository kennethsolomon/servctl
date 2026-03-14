<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_the_login_page()
    {
        $response = $this->get(route('dashboard'));
        $response->assertRedirect(route('login'));
    }

    public function test_authenticated_users_can_visit_the_dashboard()
    {
        $user = User::factory()->create();
        Server::factory()->create(['user_id' => $user->id]);
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertOk();
    }

    public function test_new_users_are_redirected_to_onboarding()
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $response = $this->get(route('dashboard'));
        $response->assertRedirect('/onboarding');
    }

    public function test_it_shows_correct_server_site_deployment_counts(): void
    {
        $user = User::factory()->create();

        $server1 = Server::factory()->create(['user_id' => $user->id]);
        $server2 = Server::factory()->create(['user_id' => $user->id]);

        $site1 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server1->id]);
        $site2 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server2->id]);
        $site3 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server1->id]);

        Deployment::factory()->create(['site_id' => $site1->id]);
        Deployment::factory()->create(['site_id' => $site2->id]);
        Deployment::factory()->create(['site_id' => $site3->id]);
        Deployment::factory()->create(['site_id' => $site1->id]);

        // Another user's data should not be counted
        $otherServer = Server::factory()->create();
        $otherSite = Site::factory()->create(['server_id' => $otherServer->id, 'user_id' => $otherServer->user_id]);
        Deployment::factory()->create(['site_id' => $otherSite->id]);

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('dashboard')
            ->where('serverCount', 2)
            ->where('siteCount', 3)
            ->where('deploymentCount', 4)
        );
    }
}
