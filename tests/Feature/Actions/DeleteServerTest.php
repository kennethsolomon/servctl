<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\DeleteServer;
use App\Actions\DeleteSite;
use App\Actions\RemoveMailDomain;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class DeleteServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_deletes_server_with_no_children(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server);

        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }

    public function test_it_cascades_through_delete_site_for_each_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $site1 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);
        $site2 = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $deleteSite->shouldReceive('execute')
            ->twice()
            ->withArgs(fn (Site $site) => in_array($site->id, [$site1->id, $site2->id]));

        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server);

        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }

    public function test_it_deletes_mail_domains_with_ssh_cleanup(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $mailDomain = MailDomain::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);
        $removeMailDomain->shouldReceive('execute')
            ->once()
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $mailDomain->id));

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server, cleanupSsh: true);

        $this->assertDatabaseMissing('mail_domains', ['id' => $mailDomain->id]);
        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }

    public function test_it_skips_mail_domain_ssh_cleanup_when_cleanup_ssh_is_false(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $mailDomain = MailDomain::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);
        $removeMailDomain->shouldNotReceive('execute');

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server, cleanupSsh: false);

        $this->assertDatabaseMissing('mail_domains', ['id' => $mailDomain->id]);
        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }

    public function test_it_deletes_unlinked_databases(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);
        $dbUser = DatabaseUser::factory()->create(['database_id' => $database->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server);

        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }

    public function test_it_continues_when_mail_domain_ssh_cleanup_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);
        $mailDomain = MailDomain::factory()->create(['server_id' => $server->id, 'user_id' => $user->id]);

        $deleteSite = Mockery::mock(DeleteSite::class);
        $removeMailDomain = Mockery::mock(RemoveMailDomain::class);
        $removeMailDomain->shouldReceive('execute')
            ->once()
            ->andThrow(new \RuntimeException('SSH connection failed'));

        $action = new DeleteServer($deleteSite, $removeMailDomain);
        $action->execute($server, cleanupSsh: true);

        $this->assertDatabaseMissing('mail_domains', ['id' => $mailDomain->id]);
        $this->assertDatabaseMissing('servers', ['id' => $server->id]);
    }
}
