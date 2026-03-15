<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LogActivity;
use App\Models\ActivityLog;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class LogActivityTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_activity_log_with_authenticated_user(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $log = LogActivity::log('test.action');

        $this->assertNotNull($log);
        $this->assertInstanceOf(ActivityLog::class, $log);
        $this->assertEquals($user->id, $log->user_id);
        $this->assertEquals('test.action', $log->action);
    }

    public function test_it_returns_null_when_no_user(): void
    {
        $log = LogActivity::log('test.action');

        $this->assertNull($log);
        $this->assertDatabaseMissing('activity_logs', ['action' => 'test.action']);
    }

    public function test_it_stores_subject_polymorphic_relation(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);
        $server = Server::factory()->create(['user_id' => $user->id]);
        ActivityLog::query()->delete();

        $log = LogActivity::log('server.rebooted', $server);

        $this->assertNotNull($log);
        $this->assertEquals(Server::class, $log->subject_type);
        $this->assertEquals($server->id, $log->subject_id);
    }

    public function test_it_stores_properties(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $log = LogActivity::log('deploy.completed', null, ['duration' => 42, 'commit' => 'abc123']);

        $this->assertNotNull($log);
        $this->assertIsArray($log->properties);
        $this->assertEquals(42, $log->properties['duration']);
        $this->assertEquals('abc123', $log->properties['commit']);
    }

    public function test_it_accepts_explicit_user_id(): void
    {
        $user = User::factory()->create();

        // No actingAs — simulate job context
        $log = LogActivity::log('job.completed', null, [], $user->id);

        $this->assertNotNull($log);
        $this->assertEquals($user->id, $log->user_id);
    }

    public function test_explicit_user_id_overrides_auth(): void
    {
        $authUser = User::factory()->create();
        $otherUser = User::factory()->create();
        $this->actingAs($authUser);

        $log = LogActivity::log('test.override', null, [], $otherUser->id);

        $this->assertNotNull($log);
        $this->assertEquals($otherUser->id, $log->user_id);
    }

    public function test_it_stores_null_subject_fields_when_no_model(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $log = LogActivity::log('system.maintenance');

        $this->assertNotNull($log);
        $this->assertNull($log->subject_type);
        $this->assertNull($log->subject_id);
    }

    public function test_it_stores_empty_properties_array(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $log = LogActivity::log('test.empty');

        $this->assertNotNull($log);
        $this->assertIsArray($log->properties);
        $this->assertEmpty($log->properties);
    }
}
