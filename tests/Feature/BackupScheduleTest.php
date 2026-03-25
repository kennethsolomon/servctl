<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Console\Commands\RunScheduledBackups;
use App\Jobs\BackupDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\Project;
use App\Models\Server;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class BackupScheduleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Project $project;

    private Database $database;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->project = Project::factory()->create(['user_id' => $this->user->id]);
        $this->database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $this->user->id,
            'project_id' => $this->project->id,
            'status' => 'active',
        ]);
    }

    public function test_update_backup_schedule(): void
    {
        $response = $this->actingAs($this->user)
            ->put("/projects/{$this->project->id}/databases/{$this->database->id}/backup-schedule", [
                'backup_frequency' => 'daily',
                'backup_retention_days' => 14,
            ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('databases', [
            'id' => $this->database->id,
            'backup_frequency' => 'daily',
            'backup_retention_days' => 14,
        ]);
    }

    public function test_update_backup_schedule_validates_frequency(): void
    {
        $response = $this->actingAs($this->user)
            ->put("/projects/{$this->project->id}/databases/{$this->database->id}/backup-schedule", [
                'backup_frequency' => 'invalid',
                'backup_retention_days' => 7,
            ]);

        $response->assertSessionHasErrors('backup_frequency');
    }

    public function test_scheduled_backup_dispatches_job_for_daily_database(): void
    {
        Queue::fake();

        $this->database->update([
            'backup_frequency' => 'daily',
            'last_backup_at' => Carbon::now()->subHours(25),
        ]);

        $this->artisan('backups:run')->assertExitCode(0);

        Queue::assertPushed(BackupDatabase::class);
    }

    public function test_scheduled_backup_skips_recently_backed_up_database(): void
    {
        Queue::fake();

        $this->database->update([
            'backup_frequency' => 'daily',
            'last_backup_at' => Carbon::now()->subHours(12),
        ]);

        $this->artisan('backups:run')->assertExitCode(0);

        Queue::assertNotPushed(BackupDatabase::class);
    }

    public function test_scheduled_backup_skips_none_frequency(): void
    {
        Queue::fake();

        $this->database->update([
            'backup_frequency' => 'none',
        ]);

        $this->artisan('backups:run')->assertExitCode(0);

        Queue::assertNotPushed(BackupDatabase::class);
    }

    public function test_cleanup_deletes_expired_backups(): void
    {
        $this->database->update([
            'backup_frequency' => 'daily',
            'backup_retention_days' => 7,
        ]);

        $expired = $this->database->backups()->create(['status' => 'completed']);
        $expired->timestamps = false;
        $expired->created_at = Carbon::now()->subDays(10);
        $expired->save();

        $recent = $this->database->backups()->create(['status' => 'completed']);
        $recent->timestamps = false;
        $recent->created_at = Carbon::now()->subDays(3);
        $recent->save();

        Queue::fake();

        $this->artisan('backups:run')->assertExitCode(0);

        $this->assertDatabaseMissing('database_backups', ['id' => $expired->id]);
        $this->assertDatabaseHas('database_backups', ['id' => $recent->id]);
    }

    public function test_first_backup_runs_immediately_when_never_backed_up(): void
    {
        Queue::fake();

        $this->database->update([
            'backup_frequency' => 'weekly',
            'last_backup_at' => null,
        ]);

        $this->artisan('backups:run')->assertExitCode(0);

        Queue::assertPushed(BackupDatabase::class);
    }
}
