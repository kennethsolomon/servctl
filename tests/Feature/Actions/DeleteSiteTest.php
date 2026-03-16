<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\DeleteSite;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DeleteSiteTest extends TestCase
{
    use RefreshDatabase;

    // --- Provisioning gate ---

    public function test_it_skips_ssh_and_deletes_unprovisioned_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);

        $this->mock(SshService::class)
            ->shouldNotReceive('connectToServer');

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_skips_ssh_for_failed_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'failed',
        ]);

        $this->mock(SshService::class)
            ->shouldNotReceive('connectToServer');

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    // --- SSH cleanup for active sites ---

    public function test_it_runs_ssh_cleanup_for_active_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'myapp.com',
            'status' => 'active',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$executedCommands) {
                $executedCommands[] = $cmd;

                return '';
            });
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh, $server) {
            $mock->shouldReceive('connectToServer')
                ->with(Mockery::on(fn ($s) => $s->id === $server->id))
                ->once()
                ->andReturn($mockSsh);
        });

        app(DeleteSite::class)->execute($site);

        $combined = implode(' ', $executedCommands);
        $this->assertStringContainsString('nginx', $combined);
        $this->assertStringContainsString('rm -rf', $combined);
        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_continues_deletion_when_ssh_connection_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'active',
        ]);

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectToServer')->once()->andReturn(null);
        });

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_logs_warning_when_ssh_throws_exception(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'active',
        ]);

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectToServer')
                ->once()
                ->andThrow(new \RuntimeException('Connection refused'));
        });

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) => str_contains($msg, 'DeleteSite') && isset($ctx['site_id']));

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_logs_warning_when_active_site_has_no_server(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'active',
        ]);

        // Delete the server so $site->server returns null on fresh access
        $server->delete();
        $site->unsetRelation('server');

        $this->mock(SshService::class)
            ->shouldNotReceive('connectToServer');

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) => str_contains($msg, 'server not found') && isset($ctx['site_id']));

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_logs_warning_when_database_ssh_drop_throws_exception(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        // Use pending so SSH site-cleanup is skipped — only DB drop SSH is attempted
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'linked_site_id' => $site->id,
        ]);

        $this->mock(SshService::class, function ($mock) {
            $mock->shouldReceive('connectToServer')
                ->once()
                ->andThrow(new \RuntimeException('DB drop failed'));
        });

        Log::shouldReceive('warning')
            ->once()
            ->withArgs(fn (string $msg, array $ctx) => str_contains($msg, 'database SSH drop failed') && isset($ctx['database_id']));

        app(DeleteSite::class)->execute($site, deleteDatabase: true);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }

    // --- Database cleanup ---

    public function test_it_preserves_linked_database_when_flag_is_false(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'linked_site_id' => $site->id,
        ]);

        app(DeleteSite::class)->execute($site, deleteDatabase: false);

        $this->assertDatabaseHas('databases', ['id' => $database->id]);
        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    public function test_it_deletes_linked_mysql_database_and_users_when_flag_is_true(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'myapp.com',
            'status' => 'active',
        ]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'name' => 'myapp_prod',
            'type' => 'mysql',
            'linked_site_id' => $site->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'myapp_user',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$executedCommands) {
                $executedCommands[] = $cmd;

                return '';
            });
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        app(DeleteSite::class)->execute($site, deleteDatabase: true);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);

        $combinedCommands = implode(' ', $executedCommands);
        $this->assertStringContainsString('DROP USER', $combinedCommands);
        $this->assertStringContainsString('DROP DATABASE', $combinedCommands);
    }

    public function test_it_deletes_linked_postgresql_database_and_users_when_flag_is_true(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'pgapp.com',
            'status' => 'active',
        ]);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'name' => 'pgapp_prod',
            'type' => 'pgsql',
            'linked_site_id' => $site->id,
        ]);
        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pgapp_user',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andReturnUsing(function (string $cmd) use (&$executedCommands) {
                $executedCommands[] = $cmd;

                return '';
            });
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        app(DeleteSite::class)->execute($site, deleteDatabase: true);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);

        $combinedCommands = implode(' ', $executedCommands);
        $this->assertStringContainsString('DROP ROLE', $combinedCommands);
        $this->assertStringContainsString('DROP DATABASE', $combinedCommands);
    }

    public function test_it_does_nothing_with_database_when_no_linked_database_exists(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);

        // Should not throw even with deleteDatabase=true and no linked DB
        app(DeleteSite::class)->execute($site, deleteDatabase: true);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
    }

    // --- Cascade deletes ---

    public function test_it_cascades_deletes_deployments_on_site_deletion(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'status' => 'pending',
        ]);

        $deployment = Deployment::factory()->create(['site_id' => $site->id]);

        app(DeleteSite::class)->execute($site);

        $this->assertDatabaseMissing('sites', ['id' => $site->id]);
        $this->assertDatabaseMissing('deployments', ['id' => $deployment->id]);
    }
}
