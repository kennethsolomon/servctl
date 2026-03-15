<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Actions\ScanProject;
use App\DTOs\DeploymentPlan;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class TemplateControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_view_template_gallery_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.templates.index', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/templates')
            ->has('templates')
        );
    }

    public function test_it_requires_auth_to_view_templates(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->get(route('projects.templates.index', $project));

        $response->assertRedirect(route('login'));
    }

    public function test_it_cannot_view_templates_for_another_users_project(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other)->get(route('projects.templates.index', $project));

        $response->assertForbidden();
    }

    public function test_it_rejects_another_users_server_id_for_scan(): void
    {
        Carbon::setTestNow(now());

        $user = User::factory()->create();
        $other = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $other->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.templates.scan', $project), [
            'server_id' => $server->id,
            'template_slug' => 'wordpress',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_requires_server_id_to_scan_template(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.templates.scan', $project), [
            'template_slug' => 'wordpress',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_requires_template_slug_to_scan_template(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.templates.scan', $project), [
            'server_id' => $server->id,
        ]);

        $response->assertSessionHasErrors('template_slug');
    }

    public function test_it_rejects_invalid_template_slug(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.templates.scan', $project), [
            'server_id' => $server->id,
            'template_slug' => 'invalid',
        ]);

        $response->assertSessionHasErrors('template_slug');
    }

    public function test_it_can_scan_template_and_returns_deployment_plan(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $fakePlan = new DeploymentPlan(
            framework: 'WordPress',
            siteType: 'wordpress',
            runtimeRequirements: [],
            extensionRequirements: [],
            serviceRequirements: [],
            environmentVariables: [],
            actionItems: [['type' => 'info', 'title' => 'Ready', 'description' => 'All good', 'suggestion' => '', 'blocking' => false, 'resolved' => true]],
            warnings: [],
            buildCommands: ['composer install'],
        );

        $this->mock(ScanProject::class)
            ->shouldReceive('execute')
            ->once()
            ->andReturn($fakePlan);

        $response = $this->actingAs($user)->post(route('projects.templates.scan', $project), [
            'server_id' => $server->id,
            'template_slug' => 'wordpress',
        ]);

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('sites/new/plan')
            ->has('plan')
            ->where('plan.framework', 'WordPress')
            ->has('plan.actionItems')
            ->has('plan.buildCommands')
        );
    }
}
