<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\CreateDatabaseUser;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class CreateDatabaseUserTest extends TestCase
{
    use RefreshDatabase;

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_it_creates_database_user_record(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql']);

        $result = app(CreateDatabaseUser::class)->handle($database, 'testuser', 'secret123');

        $this->assertInstanceOf(DatabaseUser::class, $result);
        $this->assertTrue($result->exists);
        $this->assertEquals('testuser', $result->username);
        $this->assertEquals($database->id, $result->database_id);
    }

    public function test_it_encrypts_password(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect');

        $this->mockSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql']);

        $result = app(CreateDatabaseUser::class)->handle($database, 'testuser', 'my_secret');

        $this->assertEquals('my_secret', Crypt::decryptString($result->password_encrypted));
    }

    public function test_it_creates_mysql_user_via_ssh(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mysql.*CREATE USER/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mysql.*GRANT ALL/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/mysql.*FLUSH PRIVILEGES/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql']);

        app(CreateDatabaseUser::class)->handle($database, 'testuser', 'secret123');
    }

    public function test_it_creates_postgresql_user_via_ssh(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/postgres psql.*CREATE USER/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/postgres psql.*GRANT ALL/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'postgresql']);

        app(CreateDatabaseUser::class)->handle($database, 'pguser', 'secret123');
    }

    public function test_it_still_creates_record_when_ssh_connection_fails(): void
    {
        $this->mockSshService(null);

        $database = Database::factory()->create(['type' => 'mysql']);

        $result = app(CreateDatabaseUser::class)->handle($database, 'testuser', 'secret123');

        $this->assertInstanceOf(DatabaseUser::class, $result);
        $this->assertTrue($result->exists);
        $this->assertEquals('testuser', $result->username);
    }

    public function test_it_handles_ssh_exec_exception_gracefully(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('SSH command failed'));

        $this->mockSshService($mockSsh);

        $database = Database::factory()->create(['type' => 'mysql']);

        // Should not throw — exception is caught and logged
        $result = app(CreateDatabaseUser::class)->handle($database, 'testuser', 'secret123');

        $this->assertInstanceOf(DatabaseUser::class, $result);
        $this->assertTrue($result->exists);
    }

    public function test_it_creates_record_even_when_server_is_missing(): void
    {
        $database = Database::factory()->create(['type' => 'mysql']);

        // Partial mock the database to make server()->first() return null
        $database = Mockery::mock($database)->makePartial();
        $database->shouldReceive('server->first')->andReturnNull();

        // SshService should never be called since server lookup returns null early
        $mock = Mockery::mock(SshService::class);
        $mock->shouldNotReceive('connectToServer');
        $this->instance(SshService::class, $mock);

        $result = app(CreateDatabaseUser::class)->handle($database, 'testuser', 'secret123');

        $this->assertInstanceOf(DatabaseUser::class, $result);
        $this->assertTrue($result->exists);
        $this->assertEquals('testuser', $result->username);
        $this->assertEquals($database->id, $result->database_id);
    }
}
