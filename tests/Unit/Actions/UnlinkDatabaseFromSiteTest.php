<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\LinkDatabaseToSite;
use App\Actions\UnlinkDatabaseFromSite;
use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class UnlinkDatabaseFromSiteTest extends TestCase
{
    use RefreshDatabase;

    private function linkDatabase(): array
    {
        $server = Server::factory()->create(['ip' => '10.0.0.1']);
        $database = Database::factory()->create([
            'server_id' => $server->id,
            'name' => 'app_db',
            'type' => 'mysql',
        ]);
        $site = Site::factory()->create(['server_id' => $server->id]);
        $dbUser = DatabaseUser::create([
            'database_id' => $database->id,
            'username' => 'app_user',
            'password_encrypted' => Crypt::encryptString('secret'),
        ]);

        (new LinkDatabaseToSite)->handle($database, $site, $dbUser);

        return [$database, $site];
    }

    public function test_it_clears_linked_site_id(): void
    {
        [$database, $site] = $this->linkDatabase();
        $action = new UnlinkDatabaseFromSite;

        $action->handle($database);

        $database->refresh();
        $this->assertNull($database->linked_site_id);
    }

    public function test_it_removes_all_seven_database_env_vars(): void
    {
        [$database, $site] = $this->linkDatabase();

        // Verify 7 vars exist before unlinking
        $this->assertCount(7, $site->environmentVariables()->get());

        $action = new UnlinkDatabaseFromSite;
        $action->handle($database);

        $this->assertCount(0, $site->environmentVariables()->get());
    }

    public function test_it_only_removes_database_related_env_vars(): void
    {
        [$database, $site] = $this->linkDatabase();

        // Add a non-database env var
        $site->environmentVariables()->create([
            'key' => 'APP_NAME',
            'value_encrypted' => Crypt::encryptString('MyApp'),
        ]);

        $this->assertCount(8, $site->environmentVariables()->get());

        $action = new UnlinkDatabaseFromSite;
        $action->handle($database);

        $remaining = $site->environmentVariables()->get();
        $this->assertCount(1, $remaining);
        $this->assertEquals('APP_NAME', $remaining->first()->key);
    }

    public function test_it_handles_database_with_no_linked_site(): void
    {
        $database = Database::factory()->create(['linked_site_id' => null]);
        $action = new UnlinkDatabaseFromSite;

        // Should not throw
        $action->handle($database);

        $this->assertNull($database->linked_site_id);
    }
}
