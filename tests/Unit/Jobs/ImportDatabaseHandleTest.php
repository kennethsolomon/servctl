<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ImportDatabase;
use App\Models\Database;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SFTP;
use Tests\TestCase;

final class ImportDatabaseHandleTest extends TestCase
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

    private function mockSshService(?SFTP $sftp): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectSftp')->andReturn($sftp);
        $this->instance(SshService::class, $mock);
    }

    private function createSftpMock(): SFTP&Mockery\MockInterface
    {
        $mock = Mockery::mock(SFTP::class);
        $mock->shouldReceive('put')->once()->andReturn(true);
        $mock->shouldReceive('getExitStatus')->andReturn(0);
        $mock->shouldReceive('disconnect')->once();

        return $mock;
    }

    public function test_mysql_import_sql_file(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'mysql',
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'CREATE TABLE test (id INT);');

        $mockSftp = $this->createSftpMock();
        $commands = [];
        $mockSftp->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$commands): string {
                $commands[] = $cmd;

                return '';
            });

        $this->mockSshService($mockSftp);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql');
        app()->call([$job, 'handle']);

        $this->assertCount(2, $commands);
        $this->assertMatchesRegularExpression('/mysql.*myapp_db.*< /', $commands[0]);
        $this->assertMatchesRegularExpression('/rm -f/', $commands[1]);
    }

    public function test_mysql_import_gzipped_file(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'mysql',
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'gzipped-content');

        $mockSftp = $this->createSftpMock();
        $commands = [];
        $mockSftp->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$commands): string {
                $commands[] = $cmd;

                return '';
            });

        $this->mockSshService($mockSftp);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql.gz');
        app()->call([$job, 'handle']);

        $this->assertCount(2, $commands);
        $this->assertMatchesRegularExpression('/gunzip -c.*\| mysql.*myapp_db/', $commands[0]);
        $this->assertMatchesRegularExpression('/rm -f/', $commands[1]);
    }

    public function test_postgresql_import_sql_file(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'postgresql',
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'CREATE TABLE test (id INT);');

        $mockSftp = $this->createSftpMock();
        $commands = [];
        $mockSftp->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$commands): string {
                $commands[] = $cmd;

                return '';
            });

        $this->mockSshService($mockSftp);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql');
        app()->call([$job, 'handle']);

        $this->assertCount(2, $commands);
        $this->assertMatchesRegularExpression('/sudo -u postgres psql.*myapp_db.*< /', $commands[0]);
        $this->assertMatchesRegularExpression('/rm -f/', $commands[1]);
    }

    public function test_postgresql_import_gzipped_file(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'type' => 'postgresql',
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'gzipped-content');

        $mockSftp = $this->createSftpMock();
        $commands = [];
        $mockSftp->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$commands): string {
                $commands[] = $cmd;

                return '';
            });

        $this->mockSshService($mockSftp);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql.gz');
        app()->call([$job, 'handle']);

        $this->assertCount(2, $commands);
        $this->assertMatchesRegularExpression('/gunzip -c.*\| sudo -u postgres psql.*myapp_db/', $commands[0]);
        $this->assertMatchesRegularExpression('/rm -f/', $commands[1]);
    }

    public function test_import_fails_when_sftp_returns_null(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'test');

        $this->mockSshService(null);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql');
        app()->call([$job, 'handle']);

        $this->assertFileDoesNotExist($tempFile);
    }

    public function test_import_cleans_up_temp_file_on_success(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'testdb',
            'type' => 'mysql',
        ]);

        $tempFile = tempnam(sys_get_temp_dir(), 'sql_');
        file_put_contents($tempFile, 'test');

        $mockSftp = $this->createSftpMock();
        $mockSftp->shouldReceive('exec')->andReturn('');

        $this->mockSshService($mockSftp);

        $job = new ImportDatabase($database, $tempFile, 'dump.sql');
        app()->call([$job, 'handle']);

        $this->assertFileDoesNotExist($tempFile);
    }
}
