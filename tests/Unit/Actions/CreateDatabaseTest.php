<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\CreateDatabase;
use App\Models\Database;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class CreateDatabaseTest extends TestCase
{
    use RefreshDatabase;

    private function fakeSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_it_creates_mysql_database_via_ssh(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/mysql -e.*CREATE DATABASE/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->fakeSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql', 'status' => 'pending']);

        app(CreateDatabase::class)->handle($database);

        $this->assertEquals('active', $database->fresh()->status);
    }

    public function test_it_creates_postgresql_database_via_ssh(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::pattern('/sudo -u postgres psql -c.*CREATE DATABASE/'))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->fakeSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'postgresql', 'status' => 'pending']);

        app(CreateDatabase::class)->handle($database);

        $this->assertEquals('active', $database->fresh()->status);
    }

    public function test_it_sets_status_to_failed_when_ssh_connection_fails(): void
    {
        $this->fakeSshService(null);

        $database = Database::factory()->create(['status' => 'pending']);

        app(CreateDatabase::class)->handle($database);

        $this->assertEquals('failed', $database->fresh()->status);
    }

    public function test_it_sets_status_to_failed_when_ssh_exec_throws(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('SSH command failed'));

        $this->fakeSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql', 'status' => 'pending']);

        app(CreateDatabase::class)->handle($database);

        $this->assertEquals('failed', $database->fresh()->status);
    }

    public function test_it_sanitizes_database_name(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->once()
            ->with(Mockery::on(function (string $cmd): bool {
                return str_contains($cmd, 'my_db') && ! str_contains($cmd, ';');
            }))
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->fakeSshService($mockSsh);

        $database = Database::factory()->create([
            'name' => 'my_db; DROP TABLE users;',
            'type' => 'mysql',
            'status' => 'pending',
        ]);

        app(CreateDatabase::class)->handle($database);

        $this->assertEquals('active', $database->fresh()->status);
    }

    public function test_it_passes_server_to_ssh_service(): void
    {
        $server = Server::factory()->create();
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')
            ->once()
            ->with(Mockery::on(fn ($s) => $s->id === $server->id))
            ->andReturn($mockSsh);
        $this->instance(SshService::class, $mock);

        $database = Database::factory()->create([
            'server_id' => $server->id,
            'type' => 'mysql',
            'status' => 'pending',
        ]);

        app(CreateDatabase::class)->handle($database);
    }
}
