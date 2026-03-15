<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\BackupDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class BackupDatabaseHandleTest extends TestCase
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

    public function test_mysql_backup_succeeds(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'mysql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('mkdir -p /home/backups')
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^mysqldump/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^stat/'))
            ->once()
            ->andReturn('12345');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BackupDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('completed', $backup->status);
        $this->assertNotNull($backup->filename);
        $this->assertStringContainsString('myapp_db_', $backup->filename);
        $this->assertStringEndsWith('.sql.gz', $backup->filename);
        $this->assertSame(12345, $backup->size_bytes);
    }

    public function test_postgresql_backup_succeeds(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'postgresql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('mkdir -p /home/backups')
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^sudo -u postgres pg_dump/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^stat/'))
            ->once()
            ->andReturn('67890');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BackupDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('completed', $backup->status);
        $this->assertSame(67890, $backup->size_bytes);
    }

    public function test_backup_fails_when_ssh_returns_null(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        $this->mockSshService(null);

        $job = new BackupDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }

    public function test_backup_handles_non_numeric_size_output(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'testdb',
            'type' => 'mysql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('mkdir -p /home/backups')
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^mysqldump/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/^stat/'))
            ->once()
            ->andReturn('No such file or directory');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new BackupDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('completed', $backup->status);
        $this->assertNull($backup->size_bytes);
    }

    public function test_backup_fails_on_exception(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'testdb',
            'type' => 'mysql',
        ]);

        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('mkdir -p /home/backups')
            ->once()
            ->andThrow(new \RuntimeException('SSH error'));

        $this->mockSshService($mockSsh);

        $job = new BackupDatabase($backup);
        app()->call([$job, 'handle']);

        $backup->refresh();
        $this->assertSame('failed', $backup->status);
    }
}
