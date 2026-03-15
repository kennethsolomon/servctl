<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\ActivityLog;
use App\Models\Database;
use App\Models\DatabaseBackup;
use App\Models\DatabaseUser;
use App\Models\Deployment;
use App\Models\EnvironmentVariable;
use App\Models\MailAlias;
use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\Project;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\ServerMetric;
use App\Models\ServerSshKey;
use App\Models\Service;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class RelationshipTest extends TestCase
{
    use RefreshDatabase;

    public function test_activity_log_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $log = ActivityLog::create([
            'user_id' => $user->id,
            'action' => 'test',
            'properties' => [],
        ]);

        $this->assertInstanceOf(User::class, $log->user);
        $this->assertEquals($user->id, $log->user->id);
    }

    public function test_database_belongs_to_project(): void
    {
        $project = Project::factory()->create();
        $database = Database::factory()->create(['project_id' => $project->id]);

        $this->assertInstanceOf(Project::class, $database->project);
        $this->assertEquals($project->id, $database->project->id);
    }

    public function test_database_backup_belongs_to_database(): void
    {
        $database = Database::factory()->create();
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'backup.sql.gz',
            'size_bytes' => 1024,
            'status' => 'completed',
        ]);

        $this->assertInstanceOf(Database::class, $backup->database);
        $this->assertEquals($database->id, $backup->database->id);
    }

    public function test_database_user_belongs_to_database(): void
    {
        $database = Database::factory()->create();
        $dbUser = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => 'testuser',
            'password_encrypted' => Crypt::encryptString('pass'),
        ]);

        $this->assertInstanceOf(Database::class, $dbUser->database);
        $this->assertEquals($database->id, $dbUser->database->id);
    }

    public function test_environment_variable_belongs_to_site(): void
    {
        $site = Site::factory()->create();
        $envVar = EnvironmentVariable::create([
            'site_id' => $site->id,
            'key' => 'APP_KEY',
            'value_encrypted' => Crypt::encryptString('val'),
        ]);

        $this->assertInstanceOf(Site::class, $envVar->site);
        $this->assertEquals($site->id, $envVar->site->id);
    }

    public function test_mail_alias_belongs_to_mail_domain(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
        ]);
        $alias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        $this->assertInstanceOf(MailDomain::class, $alias->mailDomain);
        $this->assertEquals($mailDomain->id, $alias->mailDomain->id);
    }

    public function test_mailbox_belongs_to_mail_domain(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'box.test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
        ]);
        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@box.test.com',
            'password_encrypted' => Crypt::encryptString('p'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        $this->assertInstanceOf(MailDomain::class, $mailbox->mailDomain);
        $this->assertEquals($mailDomain->id, $mailbox->mailDomain->id);
    }

    public function test_mail_domain_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'user.test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
        ]);

        $this->assertInstanceOf(User::class, $mailDomain->user);
        $this->assertEquals($user->id, $mailDomain->user->id);
    }

    public function test_project_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $project = Project::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $project->user);
        $this->assertEquals($user->id, $project->user->id);
    }

    public function test_project_has_many_deployments_through_sites(): void
    {
        $project = Project::factory()->create();
        $site = Site::factory()->create(['project_id' => $project->id]);
        Deployment::factory()->count(2)->create(['site_id' => $site->id]);

        $deployments = $project->deployments;

        $this->assertCount(2, $deployments);
        $this->assertInstanceOf(Deployment::class, $deployments->first());
    }

    public function test_provider_credential_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('key'),
            'label' => 'DO Key',
        ]);

        $this->assertInstanceOf(User::class, $credential->user);
        $this->assertEquals($user->id, $credential->user->id);
    }

    public function test_server_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $server->user);
        $this->assertEquals($user->id, $server->user->id);
    }

    public function test_server_has_many_databases(): void
    {
        $server = Server::factory()->create();
        Database::factory()->count(3)->create(['server_id' => $server->id]);

        $databases = $server->databases;

        $this->assertCount(3, $databases);
        $this->assertInstanceOf(Database::class, $databases->first());
    }

    public function test_server_has_many_mail_domains(): void
    {
        $server = Server::factory()->create();
        MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'mail1.test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
        ]);
        MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'mail2.test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
        ]);

        $mailDomains = $server->mailDomains;

        $this->assertCount(2, $mailDomains);
        $this->assertInstanceOf(MailDomain::class, $mailDomains->first());
    }

    public function test_server_metric_belongs_to_server(): void
    {
        $server = Server::factory()->create();
        $metric = ServerMetric::create([
            'server_id' => $server->id,
            'cpu_percent' => 50.0,
            'ram_percent' => 60.0,
            'disk_percent' => 40.0,
            'load_average' => '0.5',
            'recorded_at' => now(),
        ]);

        $this->assertInstanceOf(Server::class, $metric->server);
        $this->assertEquals($server->id, $metric->server->id);
    }

    public function test_server_ssh_key_belongs_to_server(): void
    {
        $server = Server::factory()->create();
        $sshKey = ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-rsa AAAA...',
            'private_key_encrypted' => Crypt::encryptString('key'),
            'fingerprint' => 'ab:cd:ef',
        ]);

        $this->assertInstanceOf(Server::class, $sshKey->server);
        $this->assertEquals($server->id, $sshKey->server->id);
    }

    public function test_service_belongs_to_server(): void
    {
        $server = Server::factory()->create();
        $service = Service::create([
            'server_id' => $server->id,
            'name' => 'nginx',
            'type' => 'web',
            'status' => 'running',
        ]);

        $this->assertInstanceOf(Server::class, $service->server);
        $this->assertEquals($server->id, $service->server->id);
    }

    public function test_site_url_attribute_with_active_ssl(): void
    {
        $site = Site::factory()->create([
            'domain' => 'example.com',
            'ssl_status' => 'active',
        ]);

        $this->assertEquals('https://example.com', $site->url);
    }

    public function test_site_url_attribute_without_ssl(): void
    {
        $site = Site::factory()->create([
            'domain' => 'example.com',
            'ssl_status' => 'pending',
        ]);

        $this->assertEquals('http://example.com', $site->url);
    }

    public function test_site_url_attribute_with_ip_domain(): void
    {
        $site = Site::factory()->create([
            'domain' => '192.168.1.1',
            'ssl_status' => 'active',
        ]);

        $this->assertEquals('http://192.168.1.1', $site->url);
    }

    public function test_site_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $site = Site::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $site->user);
        $this->assertEquals($user->id, $site->user->id);
    }

    public function test_site_belongs_to_project(): void
    {
        $project = Project::factory()->create();
        $site = Site::factory()->create(['project_id' => $project->id]);

        $this->assertInstanceOf(Project::class, $site->project);
        $this->assertEquals($project->id, $site->project->id);
    }

    public function test_site_domain_belongs_to_site(): void
    {
        $site = Site::factory()->create();
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'extra.com',
            'is_primary' => false,
            'force_https' => true,
            'www_redirect' => false,
        ]);

        $this->assertInstanceOf(Site::class, $domain->site);
        $this->assertEquals($site->id, $domain->site->id);
    }

    public function test_source_provider_belongs_to_user(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $this->assertInstanceOf(User::class, $provider->user);
        $this->assertEquals($user->id, $provider->user->id);
    }
}
