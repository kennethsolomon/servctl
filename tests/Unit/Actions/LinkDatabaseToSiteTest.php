<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LinkDatabaseToSite;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class LinkDatabaseToSiteTest extends TestCase
{
    use RefreshDatabase;

    private function createDatabaseWithUser(string $type = 'mysql'): array
    {
        $server = Server::factory()->create(['ip' => '10.0.0.1']);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'name' => 'app_db',
            'type' => $type,
        ]);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $dbUser = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => 'app_user',
            'password_encrypted' => Crypt::encryptString('secret123'),
        ]);

        return [$database, $site, $dbUser, $server];
    }

    public function test_it_sets_linked_site_id_on_database(): void
    {
        [$database, $site, $dbUser] = $this->createDatabaseWithUser();
        $action = new LinkDatabaseToSite;

        $action->handle($database, $site, $dbUser);

        $database->refresh();
        $this->assertEquals($site->id, $database->linked_site_id);
    }

    public function test_it_creates_seven_env_vars(): void
    {
        [$database, $site, $dbUser] = $this->createDatabaseWithUser();
        $action = new LinkDatabaseToSite;

        $action->handle($database, $site, $dbUser);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertCount(7, $keys);
        $this->assertContains('DB_CONNECTION', $keys);
        $this->assertContains('DB_HOST', $keys);
        $this->assertContains('DB_PORT', $keys);
        $this->assertContains('DB_DATABASE', $keys);
        $this->assertContains('DB_USERNAME', $keys);
        $this->assertContains('DB_PASSWORD', $keys);
        $this->assertContains('DATABASE_URL', $keys);
    }

    public function test_mysql_database_has_correct_values(): void
    {
        [$database, $site, $dbUser, $server] = $this->createDatabaseWithUser('mysql');
        $action = new LinkDatabaseToSite;

        $result = $action->handle($database, $site, $dbUser);

        $this->assertEquals('10.0.0.1', $result['host']);
        $this->assertEquals('3306', $result['port']);
        $this->assertEquals('app_db', $result['database']);
        $this->assertEquals('app_user', $result['username']);
        $this->assertEquals('secret123', $result['password']);
        $this->assertEquals('mysql://app_user:secret123@10.0.0.1:3306/app_db', $result['connection_string']);

        // Verify env vars
        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');
        $this->assertEquals('mysql', Crypt::decryptString($vars['DB_CONNECTION']));
        $this->assertEquals('3306', Crypt::decryptString($vars['DB_PORT']));
    }

    public function test_postgresql_database_has_correct_values(): void
    {
        [$database, $site, $dbUser, $server] = $this->createDatabaseWithUser('postgresql');
        $action = new LinkDatabaseToSite;

        $result = $action->handle($database, $site, $dbUser);

        $this->assertEquals('5432', $result['port']);
        $this->assertEquals('postgresql://app_user:secret123@10.0.0.1:5432/app_db', $result['connection_string']);

        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');
        $this->assertEquals('pgsql', Crypt::decryptString($vars['DB_CONNECTION']));
        $this->assertEquals('5432', Crypt::decryptString($vars['DB_PORT']));
    }

    public function test_it_uses_server_ip_as_host(): void
    {
        [$database, $site, $dbUser, $server] = $this->createDatabaseWithUser();
        $action = new LinkDatabaseToSite;

        $result = $action->handle($database, $site, $dbUser);

        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');
        $this->assertEquals($server->ip, Crypt::decryptString($vars['DB_HOST']));
    }

    public function test_it_updates_existing_env_vars_instead_of_duplicating(): void
    {
        [$database, $site, $dbUser] = $this->createDatabaseWithUser();
        $action = new LinkDatabaseToSite;

        // Link once
        $action->handle($database, $site, $dbUser);

        // Create a second database user and link again
        $dbUser2 = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => 'new_user',
            'password_encrypted' => Crypt::encryptString('newpass'),
        ]);

        $action->handle($database, $site, $dbUser2);

        // Should still have exactly 7 env vars, not 14
        $this->assertCount(7, $site->environmentVariables()->get());

        // Values should be updated
        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');
        $this->assertEquals('new_user', Crypt::decryptString($vars['DB_USERNAME']));
        $this->assertEquals('newpass', Crypt::decryptString($vars['DB_PASSWORD']));
    }

    public function test_it_returns_connection_details_array(): void
    {
        [$database, $site, $dbUser] = $this->createDatabaseWithUser();
        $action = new LinkDatabaseToSite;

        $result = $action->handle($database, $site, $dbUser);

        $this->assertIsArray($result);
        $this->assertArrayHasKey('host', $result);
        $this->assertArrayHasKey('port', $result);
        $this->assertArrayHasKey('database', $result);
        $this->assertArrayHasKey('username', $result);
        $this->assertArrayHasKey('password', $result);
        $this->assertArrayHasKey('connection_string', $result);
    }
}
