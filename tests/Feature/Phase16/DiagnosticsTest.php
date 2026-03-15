<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Actions\CheckSiteHealth;
use App\Actions\DiagnoseDeployment;
use App\DTOs\DiagnosticResult;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

final class DiagnosticsTest extends TestCase
{
    use RefreshDatabase;

    // -------------------------------------------------------------------------
    // DiagnoseDeployment tests
    // -------------------------------------------------------------------------

    public function test_it_matches_composer_install_failure(): void
    {
        $output = "Your requirements could not be resolved to an installable set of packages.\n"
            .'Problem 1 - laravel/framework requires php ^8.2';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertInstanceOf(DiagnosticResult::class, $results[0]);
    }

    public function test_it_returns_error_severity_for_composer_failure(): void
    {
        $output = 'Your requirements could not be resolved to an installable set of packages.';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertSame('error', $results[0]->severity);
    }

    public function test_it_matches_npm_ci_failure_with_lock_file_suggestion(): void
    {
        $output = "npm ci can only install packages when your package.json and package-lock.json are in sync.\n"
            .'Missing: react@18.0.0 from lock file';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertStringContainsStringIgnoringCase('lock', $results[0]->suggestion);
    }

    public function test_it_matches_npm_run_build_failure(): void
    {
        $output = "npm run build failed\nERROR: Build failed with exit code 1";

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertInstanceOf(DiagnosticResult::class, $results[0]);
    }

    public function test_it_matches_permission_denied_with_chown_suggestion(): void
    {
        $output = 'Permission denied: /var/www/html/storage/logs/laravel.log';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertStringContainsStringIgnoringCase('chown', $results[0]->suggestion);
    }

    public function test_it_matches_no_space_left_on_device(): void
    {
        $output = "No space left on device\nwrite /var/www/html/storage/app/public/file.zip: no space left on device";

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertStringContainsStringIgnoringCase('disk', $results[0]->description);
    }

    public function test_it_matches_eaddrinuse_with_port_conflict_diagnostic(): void
    {
        $output = 'Error: listen EADDRINUSE: address already in use :::3000';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertStringContainsStringIgnoringCase('port', $results[0]->description);
    }

    public function test_it_matches_allowed_memory_size_exceeded(): void
    {
        $output = 'PHP Fatal error: Allowed memory size of 134217728 bytes exhausted (tried to allocate 20480 bytes)';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertStringContainsStringIgnoringCase('memory', $results[0]->description);
    }

    public function test_it_returns_fallback_diagnostic_for_unknown_error(): void
    {
        $output = 'Some completely unknown and unrecognized error output xyz123';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        $this->assertInstanceOf(DiagnosticResult::class, $results[0]);
    }

    public function test_it_returns_error_severity_for_fallback_diagnostic(): void
    {
        $output = 'Some completely unknown and unrecognized error output xyz123';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertSame('error', $results[0]->severity);
    }

    public function test_it_returns_array_of_diagnostic_result_instances(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $results = (new DiagnoseDeployment)->execute($output);

        $this->assertNotEmpty($results);
        foreach ($results as $result) {
            $this->assertInstanceOf(DiagnosticResult::class, $result);
        }
    }

    public function test_diagnostic_result_has_severity(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        $this->assertNotEmpty($result->severity);
    }

    public function test_diagnostic_result_has_title(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        $this->assertNotEmpty($result->title);
    }

    public function test_diagnostic_result_has_description(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        $this->assertNotEmpty($result->description);
    }

    public function test_diagnostic_result_has_suggestion(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        $this->assertNotEmpty($result->suggestion);
    }

    public function test_diagnostic_result_has_steps_as_array(): void
    {
        $output = 'Permission denied: /var/www/html/storage';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        $this->assertNotEmpty($result->steps);
    }

    public function test_diagnostic_result_has_nullable_docs_url(): void
    {
        $output = 'Some completely unknown and unrecognized error output xyz123';

        $result = (new DiagnoseDeployment)->execute($output)[0];

        // fallback diagnostic has no docsUrl
        $this->assertNull($result->docsUrl);
    }

    // -------------------------------------------------------------------------
    // CheckSiteHealth tests
    // -------------------------------------------------------------------------

    public function test_it_returns_null_for_healthy_200_response(): void
    {
        Http::fake(['*' => Http::response('<html><body>Hello World</body></html>', 200)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNull($result);
    }

    public function test_it_returns_diagnostic_for_502_response(): void
    {
        Http::fake(['*' => Http::response('Bad Gateway', 502)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertInstanceOf(DiagnosticResult::class, $result);
    }

    public function test_it_returns_diagnostic_for_500_response(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertInstanceOf(DiagnosticResult::class, $result);
    }

    public function test_it_returns_diagnostic_for_404_response(): void
    {
        Http::fake(['*' => Http::response('Not Found', 404)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertInstanceOf(DiagnosticResult::class, $result);
    }

    public function test_it_returns_diagnostic_for_connection_timeout(): void
    {
        Http::fake(['*' => function () {
            throw new ConnectionException('Connection timed out');
        }]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertInstanceOf(DiagnosticResult::class, $result);
    }

    public function test_it_returns_diagnostic_for_200_with_empty_body(): void
    {
        Http::fake(['*' => Http::response('', 200)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertInstanceOf(DiagnosticResult::class, $result);
    }

    public function test_it_returns_502_diagnostic_title_about_app_not_running(): void
    {
        Http::fake(['*' => Http::response('Bad Gateway', 502)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNotNull($result);
        $this->assertMatchesRegularExpression('/not running|unavailable|gateway/i', $result->title);
    }

    public function test_it_returns_500_diagnostic_title_about_crash(): void
    {
        Http::fake(['*' => Http::response('Internal Server Error', 500)]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => 'example.com',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNotNull($result);
        $this->assertMatchesRegularExpression('/crashed|error|500/i', $result->title);
    }

    public function test_check_site_health_skips_private_rfc1918_ip(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => '192.168.1.100',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNull($result);
        Http::assertNothingSent();
    }

    public function test_check_site_health_skips_loopback_ip(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => '127.0.0.1',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNull($result);
        Http::assertNothingSent();
    }

    public function test_check_site_health_skips_link_local_aws_metadata_ip(): void
    {
        Http::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
            'domain' => '169.254.169.254',
        ]);

        $result = (new CheckSiteHealth)->execute($site);

        $this->assertNull($result);
        Http::assertNothingSent();
    }
}
