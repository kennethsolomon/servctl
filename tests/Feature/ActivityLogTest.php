<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\LogActivity;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use App\Observers\ActivityLogObserver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ActivityLogTest extends TestCase
{
    use RefreshDatabase;

    // --- Observer: created ---

    public function test_observer_logs_model_created_event(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $project = Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Test Project',
        ]);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'project.created',
            'subject_type' => Project::class,
            'subject_id' => $project->id,
        ]);

        $log = ActivityLog::where('action', 'project.created')->first();
        $this->assertNotNull($log);
        $this->assertIsArray($log->properties);
        $this->assertEquals('Test Project', $log->properties['name']);
    }

    // --- Observer: updated ---

    public function test_observer_logs_model_updated_event(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $server = Server::factory()->create(['user_id' => $user->id, 'name' => 'Old Name']);

        // Clear the created log
        ActivityLog::query()->delete();

        $server->update(['name' => 'New Name']);

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'server.updated',
            'subject_type' => Server::class,
            'subject_id' => $server->id,
        ]);
    }

    public function test_observer_skips_updated_when_no_attributes_changed(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $server = Server::factory()->create(['user_id' => $user->id]);
        ActivityLog::query()->delete();

        // Save without changes — no dirty attributes
        $server->save();

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'server.updated',
        ]);
    }

    // --- Observer: deleted ---

    public function test_observer_logs_model_deleted_event(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $project = Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Delete Me',
        ]);

        ActivityLog::query()->delete();

        $project->delete();

        $this->assertDatabaseHas('activity_logs', [
            'user_id' => $user->id,
            'action' => 'project.deleted',
            'subject_type' => Project::class,
            'subject_id' => $project->id,
        ]);
    }

    // --- Observer: skips when no auth ---

    public function test_observer_skips_logging_when_no_authenticated_user(): void
    {
        // No actingAs — simulate job context
        $user = User::factory()->create();

        Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Job Created',
        ]);

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'project.created',
        ]);
    }

    // --- Observer: skips model without trait ---

    public function test_observer_skips_model_without_logs_activity_trait(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // User model does NOT use LogsActivity trait — creating one via Eloquent
        // should NOT produce an activity log (the observer checks for the trait)
        $countBefore = ActivityLog::count();

        User::factory()->create();

        // Only the factory-created user itself should not generate an activity log
        // (User model has no LogsActivity trait)
        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'user.created',
        ]);

        // Also verify via direct observer call for explicit coverage
        $observer = new ActivityLogObserver;
        $activityLog = new ActivityLog([
            'user_id' => $user->id,
            'action' => 'test',
        ]);

        $observer->created($activityLog);
        $observer->updated($activityLog);
        $observer->deleted($activityLog);

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'activity_log.created',
        ]);
    }

    // --- LogActivity: explicit userId ---

    public function test_log_activity_with_explicit_user_id(): void
    {
        $user = User::factory()->create();

        // No actingAs — simulate job context with explicit userId
        $log = LogActivity::log(
            'database.backup_started',
            null,
            ['database' => 'myapp_prod'],
            $user->id,
        );

        $this->assertNotNull($log);
        $this->assertEquals($user->id, $log->user_id);
        $this->assertEquals('database.backup_started', $log->action);
    }

    public function test_log_activity_returns_null_when_no_user(): void
    {
        // No actingAs, no explicit userId
        $log = LogActivity::log('test.action');

        $this->assertNull($log);
    }

    public function test_log_activity_with_subject_model(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $server = Server::factory()->create(['user_id' => $user->id]);
        ActivityLog::query()->delete();

        $log = LogActivity::log('server.connection_tested', $server, ['success' => true]);

        $this->assertNotNull($log);
        $this->assertEquals('server.connection_tested', $log->action);
        $this->assertEquals(Server::class, $log->subject_type);
        $this->assertEquals($server->id, $log->subject_id);
    }

    // --- Activity page: basic ---

    public function test_activity_page_loads_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('activity.index'));

        $response->assertOk();
    }

    public function test_activity_page_returns_paginated_data(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Create enough projects to generate activity logs
        for ($i = 0; $i < 30; $i++) {
            Project::factory()->create(['user_id' => $user->id, 'name' => "Project {$i}"]);
        }

        $response = $this->actingAs($user)->get(route('activity.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 25) // 25 per page
            ->where('activities.current_page', 1)
            ->where('activities.last_page', 2)
            ->where('activities.total', 30)
        );
    }

    public function test_activity_page_second_page(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        for ($i = 0; $i < 30; $i++) {
            Project::factory()->create(['user_id' => $user->id]);
        }

        $response = $this->actingAs($user)->get(route('activity.index', ['page' => 2]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 5) // remaining 5
            ->where('activities.current_page', 2)
        );
    }

    // --- Activity page: resource_type filter ---

    public function test_activity_page_filters_by_resource_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Create a project and a server — both generate activity logs
        Project::factory()->create(['user_id' => $user->id, 'name' => 'My Project']);
        Server::factory()->create(['user_id' => $user->id, 'name' => 'My Server']);

        // Filter by project only
        $response = $this->actingAs($user)->get(route('activity.index', ['resource_type' => 'project']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
            ->where('filters.resource_type', 'project')
        );
    }

    // --- Activity page: action suffix filter ---

    public function test_activity_page_filters_by_action_suffix(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        // Create then delete a project — generates "project.created" and "project.deleted"
        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Temp']);
        $project->delete();

        // Filter by "deleted" suffix
        $response = $this->actingAs($user)->get(route('activity.index', ['action' => 'deleted']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
            ->where('filters.action', 'deleted')
        );
    }

    // --- Activity page: exact action filter ---

    public function test_activity_page_filters_by_exact_action(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Project::factory()->create(['user_id' => $user->id]);
        Server::factory()->create(['user_id' => $user->id]);

        // Filter by exact action "server.created"
        $response = $this->actingAs($user)->get(route('activity.index', ['action' => 'server.created']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
        );
    }

    // --- Activity page: combined filters ---

    public function test_activity_page_filters_by_resource_type_and_action(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $project = Project::factory()->create(['user_id' => $user->id, 'name' => 'Combo']);
        Server::factory()->create(['user_id' => $user->id]);
        $project->delete();

        // Filter by project + deleted
        $response = $this->actingAs($user)->get(route('activity.index', [
            'resource_type' => 'project',
            'action' => 'deleted',
        ]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
        );
    }

    // --- Activity page: empty filters ---

    public function test_activity_page_returns_all_with_no_filters(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Project::factory()->create(['user_id' => $user->id]);
        Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('activity.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 2) // project.created + server.created
            ->where('filters.resource_type', null)
            ->where('filters.action', null)
            ->has('resourceTypes')
            ->has('actionTypes')
        );
    }

    // --- Activity page: invalid filter ignored ---

    public function test_activity_page_ignores_invalid_resource_type(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Project::factory()->create(['user_id' => $user->id]);

        // Invalid resource type should be ignored (returns all)
        $response = $this->actingAs($user)->get(route('activity.index', ['resource_type' => 'nonexistent']));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
        );
    }

    // --- Observer: activityActionPrefix uses snake_case ---

    public function test_observer_uses_correct_action_prefix(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $server = Server::factory()->create(['user_id' => $user->id]);

        // Server model should produce "server.created"
        $this->assertDatabaseHas('activity_logs', [
            'action' => 'server.created',
        ]);

        // activityProperties should contain name and ip
        $log = ActivityLog::where('action', 'server.created')->first();
        $this->assertNotNull($log);
        $this->assertIsArray($log->properties);
        $this->assertArrayHasKey('name', $log->properties);
        $this->assertArrayHasKey('ip', $log->properties);
    }

    // --- Scoping: user only sees own activities ---

    public function test_activity_page_only_shows_own_activities(): void
    {
        $user1 = User::factory()->create();
        $user2 = User::factory()->create();

        $this->actingAs($user1);
        Project::factory()->create(['user_id' => $user1->id]);

        $this->actingAs($user2);
        Project::factory()->create(['user_id' => $user2->id]);

        // user1 should only see their own activity
        $response = $this->actingAs($user1)->get(route('activity.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('activity/index')
            ->has('activities.data', 1)
        );
    }
}
