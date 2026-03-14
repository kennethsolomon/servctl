<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\LogActivity;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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

        $project = Project::factory()->create([
            'user_id' => $user->id,
            'name' => 'Job Created',
        ]);

        $this->assertDatabaseMissing('activity_logs', [
            'action' => 'project.created',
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

    // --- Activity page ---

    public function test_activity_page_loads_for_authenticated_user(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('activity.index'));

        $response->assertOk();
    }
}
