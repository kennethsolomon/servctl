<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class RestoreDatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'testdb_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        RestoreDatabase::dispatch($backup);

        Queue::assertPushed(RestoreDatabase::class, function (RestoreDatabase $job) use ($backup) {
            return $job->backup->id === $backup->id;
        });
    }

    public function test_job_has_correct_backup_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'testdb_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $job = new RestoreDatabase($backup);

        $this->assertSame($backup->id, $job->backup->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'testdb_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $job = new RestoreDatabase($backup);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(RestoreDatabase::class, $unserialized);
        $this->assertSame($backup->id, $unserialized->backup->id);
    }
}
