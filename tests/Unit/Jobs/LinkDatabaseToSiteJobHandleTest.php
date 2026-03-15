<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\LinkDatabaseToSite;
use App\Jobs\LinkDatabaseToSiteJob;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class LinkDatabaseToSiteJobHandleTest extends TestCase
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

    public function test_handle_links_database_to_site(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'status' => 'active',
        ]);
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);
        $dbUser = DatabaseUser::factory()->create(['database_id' => $database->id]);

        $mockAction = Mockery::mock(LinkDatabaseToSite::class);
        $mockAction->shouldReceive('handle')
            ->with(
                Mockery::on(fn (Database $db) => $db->id === $database->id),
                Mockery::on(fn (Site $s) => $s->id === $site->id),
                Mockery::on(fn (DatabaseUser $u) => $u->id === $dbUser->id),
            )
            ->once()
            ->andReturn([
                'host' => '127.0.0.1',
                'port' => '3306',
                'database' => $database->name,
                'username' => $dbUser->username,
                'password' => 'secret',
                'connection_string' => 'mysql://...',
            ]);

        $this->instance(LinkDatabaseToSite::class, $mockAction);

        $job = new LinkDatabaseToSiteJob($database, $site);
        app()->call([$job, 'handle']);
    }

    public function test_handle_returns_early_when_database_not_active(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'status' => 'pending',
        ]);
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $mockAction = Mockery::mock(LinkDatabaseToSite::class);
        $mockAction->shouldNotReceive('handle');

        $this->instance(LinkDatabaseToSite::class, $mockAction);

        $job = new LinkDatabaseToSiteJob($database, $site);
        app()->call([$job, 'handle']);
    }

    public function test_handle_returns_early_when_no_database_user_exists(): void
    {
        $database = Database::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'status' => 'active',
        ]);
        $site = Site::factory()->create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
        ]);

        $mockAction = Mockery::mock(LinkDatabaseToSite::class);
        $mockAction->shouldNotReceive('handle');

        $this->instance(LinkDatabaseToSite::class, $mockAction);

        $job = new LinkDatabaseToSiteJob($database, $site);
        app()->call([$job, 'handle']);
    }
}
