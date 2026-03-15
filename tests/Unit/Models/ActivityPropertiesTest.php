<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Enums\MailMode;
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
use App\Models\Service;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\SourceProvider;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ActivityPropertiesTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_activity_properties(): void
    {
        $server = Server::factory()->create(['name' => 'web-01', 'ip' => '10.0.0.1']);

        $props = $server->activityProperties();

        $this->assertSame(['name', 'ip'], array_keys($props));
        $this->assertSame('web-01', $props['name']);
        $this->assertSame('10.0.0.1', $props['ip']);
    }

    public function test_site_activity_properties(): void
    {
        $site = Site::factory()->create(['domain' => 'example.com', 'type' => 'laravel']);

        $props = $site->activityProperties();

        $this->assertSame(['domain', 'type'], array_keys($props));
        $this->assertSame('example.com', $props['domain']);
        $this->assertSame('laravel', $props['type']);
    }

    public function test_project_activity_properties(): void
    {
        $project = Project::factory()->create(['name' => 'My App']);

        $props = $project->activityProperties();

        $this->assertSame(['name'], array_keys($props));
        $this->assertSame('My App', $props['name']);
    }

    public function test_database_activity_properties(): void
    {
        $database = Database::factory()->create(['name' => 'app_db', 'type' => 'mysql']);

        $props = $database->activityProperties();

        $this->assertSame(['name', 'type'], array_keys($props));
        $this->assertSame('app_db', $props['name']);
        $this->assertSame('mysql', $props['type']);
    }

    public function test_deployment_activity_properties(): void
    {
        $deployment = Deployment::factory()->create(['branch' => 'main', 'status' => 'pending']);

        $props = $deployment->activityProperties();

        $this->assertSame(['branch', 'status'], array_keys($props));
        $this->assertSame('main', $props['branch']);
        $this->assertSame('pending', $props['status']);
    }

    public function test_source_provider_activity_properties(): void
    {
        $provider = SourceProvider::factory()->create(['provider' => 'github', 'name' => 'John']);

        $props = $provider->activityProperties();

        $this->assertSame(['provider', 'name'], array_keys($props));
        $this->assertSame('github', $props['provider']);
        $this->assertSame('John', $props['name']);
    }

    public function test_provider_credential_activity_properties(): void
    {
        $user = \App\Models\User::factory()->create();
        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'vultr',
            'api_key_encrypted' => encrypt('key'),
            'label' => 'Vultr Key',
        ]);

        $props = $credential->activityProperties();

        $this->assertSame(['provider', 'label'], array_keys($props));
        $this->assertSame('vultr', $props['provider']);
        $this->assertSame('Vultr Key', $props['label']);
    }

    public function test_mail_domain_activity_properties(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'mail.test.com',
            'status' => 'active',
            'mail_mode' => MailMode::Standard,
        ]);

        $props = $mailDomain->activityProperties();

        $this->assertSame(['domain', 'mail_mode'], array_keys($props));
        $this->assertSame('mail.test.com', $props['domain']);
        $this->assertSame('standard', $props['mail_mode']);
    }

    public function test_mail_domain_activity_properties_with_none_mode(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'mail2.test.com',
            'status' => 'active',
        ]);

        $props = $mailDomain->activityProperties();

        $this->assertSame('none', $props['mail_mode']);
    }

    public function test_mailbox_activity_properties(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'box.test.com',
            'status' => 'active',
        ]);
        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@box.test.com',
            'password_encrypted' => encrypt('pass'),
            'quota_mb' => 500,
            'status' => 'active',
        ]);

        $props = $mailbox->activityProperties();

        $this->assertSame(['email'], array_keys($props));
        $this->assertSame('user@box.test.com', $props['email']);
    }

    public function test_mail_alias_activity_properties(): void
    {
        $server = Server::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $server->user_id,
            'domain' => 'alias.test.com',
            'status' => 'active',
        ]);
        $alias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@alias.test.com',
            'destination' => 'admin@alias.test.com',
        ]);

        $props = $alias->activityProperties();

        $this->assertSame(['source', 'destination'], array_keys($props));
        $this->assertSame('info@alias.test.com', $props['source']);
        $this->assertSame('admin@alias.test.com', $props['destination']);
    }

    public function test_database_user_activity_properties(): void
    {
        $database = Database::factory()->create();
        $dbUser = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => 'app_user',
            'password_encrypted' => encrypt('secret'),
        ]);

        $props = $dbUser->activityProperties();

        $this->assertSame(['username'], array_keys($props));
        $this->assertSame('app_user', $props['username']);
    }

    public function test_database_backup_activity_properties(): void
    {
        $database = Database::factory()->create();
        $backup = DatabaseBackup::create([
            'database_id' => $database->id,
            'filename' => 'backup_2024.sql.gz',
            'size_bytes' => 1024,
            'status' => 'completed',
        ]);

        $props = $backup->activityProperties();

        $this->assertSame(['filename', 'status'], array_keys($props));
        $this->assertSame('backup_2024.sql.gz', $props['filename']);
        $this->assertSame('completed', $props['status']);
    }

    public function test_environment_variable_activity_properties(): void
    {
        $site = Site::factory()->create();
        $envVar = EnvironmentVariable::create([
            'site_id' => $site->id,
            'key' => 'APP_KEY',
            'value_encrypted' => encrypt('base64:abc123'),
        ]);

        $props = $envVar->activityProperties();

        $this->assertSame(['key'], array_keys($props));
        $this->assertSame('APP_KEY', $props['key']);
    }

    public function test_site_domain_activity_properties(): void
    {
        $site = Site::factory()->create();
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'www.example.com',
            'is_primary' => true,
            'force_https' => true,
            'www_redirect' => false,
            'ssl_status' => 'active',
        ]);

        $props = $domain->activityProperties();

        $this->assertSame(['domain'], array_keys($props));
        $this->assertSame('www.example.com', $props['domain']);
    }

    public function test_service_activity_properties(): void
    {
        $server = Server::factory()->create();
        $service = Service::create([
            'server_id' => $server->id,
            'name' => 'nginx',
            'type' => 'nginx',
            'status' => 'active',
        ]);

        $props = $service->activityProperties();

        $this->assertSame(['name', 'status'], array_keys($props));
        $this->assertSame('nginx', $props['name']);
        $this->assertSame('active', $props['status']);
    }
}
