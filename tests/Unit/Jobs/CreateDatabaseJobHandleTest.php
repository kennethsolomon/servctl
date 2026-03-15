<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\CreateDatabase;
use App\Actions\CreateDatabaseUser;
use App\Jobs\CreateDatabaseJob;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class CreateDatabaseJobHandleTest extends TestCase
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

    public function test_handle_creates_database_and_auto_creates_user(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'status' => 'pending',
        ]);

        $mockCreateDb = Mockery::mock(CreateDatabase::class);
        $mockCreateDb->shouldReceive('handle')
            ->once()
            ->andReturnUsing(function (Database $db): void {
                $db->update(['status' => 'active']);
            });

        $mockCreateDbUser = Mockery::mock(CreateDatabaseUser::class);
        $mockCreateDbUser->shouldReceive('handle')
            ->once()
            ->andReturnUsing(function (Database $db, string $username, string $password) {
                return DatabaseUser::factory()->create([
                    'database_id' => $db->id,
                    'username' => $username,
                ]);
            });

        $this->instance(CreateDatabase::class, $mockCreateDb);
        $this->instance(CreateDatabaseUser::class, $mockCreateDbUser);

        $job = new CreateDatabaseJob($database);
        app()->call([$job, 'handle']);

        $database->refresh();
        $this->assertSame('active', $database->status);
        $this->assertSame(1, $database->databaseUsers()->count());
    }

    public function test_handle_stops_when_database_creation_fails(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'status' => 'pending',
        ]);

        $mockCreateDb = Mockery::mock(CreateDatabase::class);
        $mockCreateDb->shouldReceive('handle')->once()->andReturnUsing(function (Database $db): void {
            $db->update(['status' => 'failed']);
        });

        $mockCreateDbUser = Mockery::mock(CreateDatabaseUser::class);
        $mockCreateDbUser->shouldNotReceive('handle');

        $this->instance(CreateDatabase::class, $mockCreateDb);
        $this->instance(CreateDatabaseUser::class, $mockCreateDbUser);

        $job = new CreateDatabaseJob($database);
        app()->call([$job, 'handle']);

        $database->refresh();
        $this->assertSame('failed', $database->status);
    }

    public function test_handle_skips_user_creation_when_user_already_exists(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'myapp_db',
            'status' => 'pending',
        ]);

        // Pre-create a database user
        DatabaseUser::factory()->create(['database_id' => $database->id]);

        $mockCreateDb = Mockery::mock(CreateDatabase::class);
        $mockCreateDb->shouldReceive('handle')->once()->andReturnUsing(function (Database $db): void {
            $db->update(['status' => 'active']);
        });

        $mockCreateDbUser = Mockery::mock(CreateDatabaseUser::class);
        $mockCreateDbUser->shouldNotReceive('handle');

        $this->instance(CreateDatabase::class, $mockCreateDb);
        $this->instance(CreateDatabaseUser::class, $mockCreateDbUser);

        $job = new CreateDatabaseJob($database);
        app()->call([$job, 'handle']);

        $database->refresh();
        $this->assertSame('active', $database->status);
        $this->assertSame(1, $database->databaseUsers()->count());
    }

    public function test_handle_generates_username_from_database_name(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'name' => 'my_app_database',
            'status' => 'pending',
        ]);

        $mockCreateDb = Mockery::mock(CreateDatabase::class);
        $mockCreateDb->shouldReceive('handle')->once()->andReturnUsing(function (Database $db): void {
            $db->update(['status' => 'active']);
        });

        $capturedUsername = null;
        $mockCreateDbUser = Mockery::mock(CreateDatabaseUser::class);
        $mockCreateDbUser->shouldReceive('handle')->once()->andReturnUsing(
            function (Database $db, string $username, string $password) use (&$capturedUsername) {
                $capturedUsername = $username;

                return DatabaseUser::factory()->create([
                    'database_id' => $db->id,
                    'username' => $username,
                ]);
            }
        );

        $this->instance(CreateDatabase::class, $mockCreateDb);
        $this->instance(CreateDatabaseUser::class, $mockCreateDbUser);

        $job = new CreateDatabaseJob($database);
        app()->call([$job, 'handle']);

        $this->assertSame('my_app_database_user', $capturedUsername);
    }
}
