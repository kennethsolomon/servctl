<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RestoreDatabaseHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_mysql_restore_succeeds(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'mysql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'myapp_db_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^gunzip.*\| mysql/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('completed', $backup->status);
        $this->assertNotNull($backup->restored_at);
    }

    public function test_postgresql_restore_succeeds(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'postgresql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'myapp_db_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^gunzip.*\| sudo -u postgres psql/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('completed', $backup->status);
        $this->assertNotNull($backup->restored_at);
    }

    public function test_restore_fails_when_ssh_returns_null(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'testdb_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $this->mockSshService(null);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }

    public function test_restore_fails_with_invalid_filename(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => '../etc/passwd',
            'status' => 'completed',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }

    public function test_restore_fails_with_null_filename(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => null,
            'status' => 'completed',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }

    public function test_restore_fails_on_exception(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'testdb',
            'type' => 'mysql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'testdb_2026_03_15_120000.sql.gz',
            'status' => 'completed',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('SSH error'));

        $this->mockSshService($mockSsh);

        $job = new RestoreDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }
}
