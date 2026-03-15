<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\CreateDatabaseUser;
use App\Actions\LinkDatabaseToSite;
use App\Actions\UnlinkDatabaseFromSite;
use App\Jobs\BackupDatabase;
use App\Jobs\RestoreDatabase;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use App\Models\Project;
use App\Models\Server;
use App\Models\ServerSshKey;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DatabaseTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_create_a_database_with_valid_data(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'name' => 'myapp_production',
            'type' => 'mysql',
        ]);

        $response->assertRedirect(route('projects.show', $project));

        $this->assertDatabaseHas('databases', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'name' => 'myapp_production',
            'type' => 'mysql',
            'status' => 'pending',
        ]);
    }

    public function test_it_validates_database_creation_name_required(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_it_validates_database_creation_server_id_must_exist(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => 99999,
            'name' => 'test_db',
            'type' => 'mysql',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_validates_database_creation_type_must_be_valid(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('projects.databases.store', $project), [
            'server_id' => $server->id,
            'name' => 'test_db',
            'type' => 'mongodb',
        ]);

        $response->assertSessionHasErrors('type');
    }

    public function test_it_can_view_database_detail_page(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->get(route('projects.databases.show', [$project, $database]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/show')
            ->has('database')
            ->where('database.id', $database->id)
        );
    }

    public function test_it_can_delete_a_database(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create(['user_id' => $user->id, 'server_id' => $server->id, 'project_id' => $project->id]);

        $response = $this->actingAs($user)->delete(route('projects.databases.destroy', [$project, $database]));

        $response->assertRedirect(route('projects.show', $project));
        $this->assertDatabaseMissing('databases', ['id' => $database->id]);
    }

    // ── create (render create page) ──────────────────────────────

    public function test_it_can_render_database_create_page(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('projects.databases.create', $project));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/create')
            ->has('project')
            ->has('servers')
        );
    }

    public function test_it_forbids_create_page_for_other_users_project(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->get(route('projects.databases.create', $project));

        $response->assertForbidden();
    }

    // ── revealCredentials ────────────────────────────────────────

    public function test_it_can_reveal_database_credentials(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);

        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'app_user',
            'password_encrypted' => Crypt::encryptString('my-secret-pw'),
        ]);

        $response = $this->actingAs($user)->getJson(route('projects.databases.credentials', [$project, $database]));

        $response->assertOk();
        $response->assertJsonFragment(['password' => 'my-secret-pw']);
        $response->assertJsonStructure(['password', 'connection_string', 'laravel_env', 'database_url']);
    }

    public function test_it_returns_404_when_no_credentials_available(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->getJson(route('projects.databases.credentials', [$project, $database]));

        $response->assertNotFound();
        $response->assertJsonFragment(['error' => 'No credentials available.']);
    }

    public function test_it_forbids_revealing_credentials_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->getJson(route('projects.databases.credentials', [$project, $database]));

        $response->assertForbidden();
    }

    // ── storeUser ────────────────────────────────────────────────

    public function test_it_can_create_a_database_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $this->app->bind(CreateDatabaseUser::class, fn () => new class
        {
            public function handle(mixed $database, string $username, string $password): DatabaseUser
            {
                return $database->databaseUsers()->create([
                    'username' => $username,
                    'password_encrypted' => Crypt::encryptString($password),
                ]);
            }
        });

        $response = $this->actingAs($user)->post(route('projects.databases.users.store', [$project, $database]), [
            'username' => 'new_user',
            'password' => 'securepassword123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message');
        $this->assertDatabaseHas('database_users', [
            'database_id' => $database->id,
            'username' => 'new_user',
        ]);
    }

    public function test_it_validates_store_user_username_required(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.store', [$project, $database]), [
            'password' => 'securepassword123',
        ]);

        $response->assertSessionHasErrors('username');
    }

    public function test_it_validates_store_user_password_min_length(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.store', [$project, $database]), [
            'username' => 'new_user',
            'password' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_it_validates_store_user_username_format(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.store', [$project, $database]), [
            'username' => '123invalid',
            'password' => 'securepassword123',
        ]);

        $response->assertSessionHasErrors('username');
    }

    public function test_it_forbids_creating_user_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.store', [$project, $database]), [
            'username' => 'new_user',
            'password' => 'securepassword123',
        ]);

        $response->assertForbidden();
    }

    // ── destroyUser ──────────────────────────────────────────────

    public function test_it_can_delete_a_database_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'drop_me',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'User deleted.');
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
    }

    public function test_it_returns_404_when_deleting_user_from_wrong_database(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $otherDatabase = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $otherDatabase->id,
            'username' => 'wrong_db_user',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertNotFound();
    }

    public function test_it_forbids_deleting_user_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'not_yours',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertForbidden();
    }

    // ── resetPassword ────────────────────────────────────────────

    public function test_it_can_reset_database_user_password(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'reset_me',
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-secure-password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Password updated.');

        $dbUser->refresh();
        $this->assertEquals('new-secure-password', Crypt::decryptString($dbUser->password_encrypted));
    }

    public function test_it_validates_reset_password_min_length(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'reset_me',
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_it_returns_404_when_resetting_password_for_wrong_database_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $otherDatabase = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $otherDatabase->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-secure-password',
        ]);

        $response->assertNotFound();
    }

    public function test_it_forbids_resetting_password_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-secure-password',
        ]);

        $response->assertForbidden();
    }

    // ── linkSite ─────────────────────────────────────────────────

    public function test_it_can_link_database_to_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'link_user',
        ]);

        $this->app->bind(LinkDatabaseToSite::class, fn () => new class
        {
            public function handle(mixed $database, mixed $site, mixed $dbUser): array
            {
                return [
                    'host' => '127.0.0.1',
                    'port' => '3306',
                    'database' => 'test_db',
                    'username' => 'link_user',
                    'password' => 'secret',
                    'connection_string' => 'mysql://link_user:secret@127.0.0.1:3306/test_db',
                ];
            }
        });

        $response = $this->actingAs($user)->post(route('projects.databases.link-site', [$project, $database]), [
            'site_id' => $site->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message');
    }

    public function test_it_returns_flash_when_linking_without_database_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.link-site', [$project, $database]), [
            'site_id' => $site->id,
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'No database user found. Create a user first.');
    }

    public function test_it_validates_link_site_requires_site_id(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.link-site', [$project, $database]), []);

        $response->assertSessionHasErrors('site_id');
    }

    public function test_it_forbids_linking_site_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $site = Site::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.link-site', [$project, $database]), [
            'site_id' => $site->id,
        ]);

        $response->assertForbidden();
    }

    // ── unlinkSite ───────────────────────────────────────────────

    public function test_it_can_unlink_database_from_site(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'linked_site_id' => $site->id,
        ]);

        $this->app->bind(UnlinkDatabaseFromSite::class, fn () => new class
        {
            public function handle(mixed $database): void {}
        });

        $response = $this->actingAs($user)->delete(route('projects.databases.unlink-site', [$project, $database]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Database unlinked.');
    }

    public function test_it_forbids_unlinking_site_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.unlink-site', [$project, $database]));

        $response->assertForbidden();
    }

    // ── backup ───────────────────────────────────────────────────

    public function test_it_can_dispatch_database_backup(): void
    {
        Bus::fake([BackupDatabase::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.backup', [$project, $database]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Backup has been queued.');

        $this->assertDatabaseHas('database_backups', [
            'database_id' => $database->id,
            'status' => 'pending',
        ]);

        Bus::assertDispatched(BackupDatabase::class);
    }

    public function test_it_forbids_backup_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.backup', [$project, $database]));

        $response->assertForbidden();
    }

    // ── restore ──────────────────────────────────────────────────

    public function test_it_can_dispatch_database_restore(): void
    {
        Bus::fake([RestoreDatabase::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $backup = $database->backups()->create([
            'status' => 'completed',
            'filename' => 'backup_2026.sql.gz',
        ]);

        $url = "/projects/{$project->id}/databases/{$database->id}/backups/{$backup->id}/restore";
        $response = $this->actingAs($user)->post($url);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Restore has been queued.');

        Bus::assertDispatched(RestoreDatabase::class);
    }

    public function test_it_returns_404_when_restoring_backup_from_wrong_database(): void
    {
        Bus::fake([RestoreDatabase::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);
        $otherDatabase = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $backup = $otherDatabase->backups()->create([
            'status' => 'completed',
            'filename' => 'backup_wrong.sql.gz',
        ]);

        $url = "/projects/{$project->id}/databases/{$database->id}/backups/{$backup->id}/restore";
        $response = $this->actingAs($user)->post($url);

        $response->assertNotFound();
    }

    public function test_it_forbids_restore_for_other_users_database(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);
        $project = Project::factory()->create(['user_id' => $otherUser->id]);
        $database = Database::factory()->create([
            'user_id' => $otherUser->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $backup = $database->backups()->create([
            'status' => 'completed',
            'filename' => 'backup_other.sql.gz',
        ]);

        $url = "/projects/{$project->id}/databases/{$database->id}/backups/{$backup->id}/restore";
        $response = $this->actingAs($user)->post($url);

        $response->assertForbidden();
    }

    // ── show connection info ────────────────────────────────────

    public function test_it_shows_mysql_connection_info_when_database_has_users(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.1']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);

        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'app_user',
            'password_encrypted' => Crypt::encryptString('secret123'),
        ]);

        $response = $this->actingAs($user)->get(route('projects.databases.show', [$project, $database]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/show')
            ->has('connectionInfo')
            ->where('connectionInfo.host', '10.0.0.1')
            ->where('connectionInfo.port', '3306')
            ->where('connectionInfo.database', $database->name)
            ->where('connectionInfo.username', 'app_user')
        );
    }

    public function test_it_shows_postgresql_connection_info_when_database_has_users(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '192.168.1.50']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'postgresql',
        ]);

        DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_user',
            'password_encrypted' => Crypt::encryptString('pg-secret'),
        ]);

        $response = $this->actingAs($user)->get(route('projects.databases.show', [$project, $database]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/show')
            ->has('connectionInfo')
            ->where('connectionInfo.host', '192.168.1.50')
            ->where('connectionInfo.port', '5432')
            ->where('connectionInfo.database', $database->name)
            ->where('connectionInfo.username', 'pg_user')
        );
    }

    public function test_it_shows_null_connection_info_when_database_has_no_users(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        $response = $this->actingAs($user)->get(route('projects.databases.show', [$project, $database]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/databases/show')
            ->where('connectionInfo', null)
        );
    }

    // ── SSH failure paths (connectSsh, sshDropUser, sshChangePassword) ──

    public function test_destroy_user_succeeds_when_ssh_connection_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);

        // Create SSH key so connectSsh enters the try block (lines 240-254)
        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-rsa AAAA...',
            'private_key_encrypted' => Crypt::encryptString('not-a-real-key'),
            'fingerprint' => 'aa:bb:cc:dd',
        ]);

        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'drop_me',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'User deleted.');
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
    }

    public function test_reset_password_succeeds_when_ssh_connection_fails(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);

        // Create SSH key so connectSsh enters the try block (lines 240-254)
        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-rsa AAAA...',
            'private_key_encrypted' => Crypt::encryptString('not-a-real-key'),
            'fingerprint' => 'aa:bb:cc:dd',
        ]);

        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'reset_me',
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-secure-password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Password updated.');

        $dbUser->refresh();
        $this->assertEquals('new-secure-password', Crypt::decryptString($dbUser->password_encrypted));
    }

    public function test_destroy_user_succeeds_when_server_has_no_ssh_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'postgresql',
        ]);

        // No SSH key — connectSsh returns null at line 237
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_drop_me',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'User deleted.');
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
    }

    public function test_reset_password_succeeds_when_server_has_no_ssh_key(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'postgresql',
        ]);

        // No SSH key — connectSsh returns null at line 237
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_reset_me',
        ]);

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-pg-password',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Password updated.');

        $dbUser->refresh();
        $this->assertEquals('new-pg-password', Crypt::decryptString($dbUser->password_encrypted));
    }

    // ── SSH success paths (mocked SSH) ────────────────────────────

    public function test_destroy_user_executes_mysql_drop_user_via_ssh(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'drop_me',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('mysql -e '.escapeshellarg("DROP USER IF EXISTS 'drop_me'@'%'"))
            ->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'User deleted.');
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
    }

    public function test_destroy_user_executes_postgresql_drop_user_via_ssh(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'postgresql',
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_drop_user',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('sudo -u postgres psql -c '.escapeshellarg('DROP USER IF EXISTS pg_drop_user'))
            ->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->delete(route('projects.databases.users.destroy', [$project, $database, $dbUser]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'User deleted.');
        $this->assertDatabaseMissing('database_users', ['id' => $dbUser->id]);
    }

    public function test_reset_password_executes_mysql_alter_user_via_ssh(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'mysql',
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'mysql_user',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('MYSQL_PWD='.escapeshellarg('new-password-123').' mysql -e '.escapeshellarg("ALTER USER 'mysql_user'@'%' IDENTIFIED BY 'new-password-123'"))
            ->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'new-password-123',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Password updated.');

        $dbUser->refresh();
        $this->assertEquals('new-password-123', Crypt::decryptString($dbUser->password_encrypted));
    }

    public function test_reset_password_executes_postgresql_alter_user_via_ssh(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $database = Database::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'type' => 'postgresql',
        ]);
        $dbUser = DatabaseUser::factory()->create([
            'database_id' => $database->id,
            'username' => 'pg_user',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with('PGPASSWORD='.escapeshellarg('pg-new-pass').' sudo -u postgres psql -c '.escapeshellarg("ALTER USER pg_user WITH PASSWORD 'pg-new-pass'"))
            ->once();
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh) {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $response = $this->actingAs($user)->post(route('projects.databases.users.reset-password', [$project, $database, $dbUser]), [
            'password' => 'pg-new-pass',
        ]);

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Password updated.');

        $dbUser->refresh();
        $this->assertEquals('pg-new-pass', Crypt::decryptString($dbUser->password_encrypted));
    }

    // ── auth guard ───────────────────────────────────────────────

    public function test_it_requires_auth_for_database_routes(): void
    {
        $project = Project::factory()->create();
        $database = Database::factory()->create(['project_id' => $project->id]);

        $this->get(route('projects.databases.create', $project))->assertRedirect(route('login'));
        $this->getJson(route('projects.databases.credentials', [$project, $database]))->assertUnauthorized();
    }
}
