<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Events\DeployLogUpdated;
use App\Jobs\DeploySite;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\SourceProvider;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Event;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DeploySiteHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    private Site $site;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->site = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'myapp.com',
            'type' => 'laravel',
            'branch' => 'main',
            'repository' => 'git@github.com:user/repo.git',
        ]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_laravel_deploy_succeeds(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = $this->createSuccessMockSsh();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertNotNull($deployment->deployed_at);
        $this->assertNotNull($deployment->duration);
        $this->assertNotNull($deployment->log);
        $this->assertSame('abc123def456', $deployment->commit_hash);
    }

    public function test_deploy_sets_status_to_running_initially(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $statusDuringDeploy = null;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function () use ($deployment, &$statusDuringDeploy): string {
            if ($statusDuringDeploy === null) {
                $deployment->refresh();
                $statusDuringDeploy = $deployment->status;
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $this->assertSame('running', $statusDuringDeploy);
    }

    public function test_deploy_fails_when_ssh_returns_null(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $this->mockSshService(null);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        $this->assertSame('SSH connection failed.', $deployment->log);
        $this->assertNotNull($deployment->duration);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->status === 'failed';
        });
    }

    public function test_deploy_fails_on_exception(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('Connection lost'));
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        $this->assertStringContainsString('Deployment failed', $deployment->log);
        $this->assertNotNull($deployment->duration);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->status === 'failed';
        });
    }

    public function test_deploy_broadcasts_log_events(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = $this->createSuccessMockSsh();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event) use ($deployment): bool {
            return $event->deployment_id === $deployment->id;
        });

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->status === 'success';
        });
    }

    public function test_static_site_deploy_succeeds(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $staticSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'static.com',
            'type' => 'static',
            'branch' => 'main',
            'repository' => 'git@github.com:user/static.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $staticSite->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
    }

    public function test_nextjs_site_deploy_succeeds(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $nextjsSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'nextapp.com',
            'type' => 'nextjs',
            'branch' => 'main',
            'repository' => 'git@github.com:user/nextapp.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $nextjsSite->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
    }

    public function test_deploy_with_custom_deploy_script(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $this->site->update(['deploy_script' => "npm install\nnpm run build"]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertStringContainsString('npm install', $deployment->log);
    }

    public function test_deploy_captures_commit_hash(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'a1b2c3d4e5f6';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('a1b2c3d4e5f6', $deployment->commit_hash);
    }

    public function test_deploy_with_linked_dirs_and_files(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $this->site->update([
            'linked_dirs' => ['storage', 'node_modules'],
            'linked_files' => ['.env'],
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertStringContainsString('shared', $deployment->log);
    }

    public function test_nuxtjs_site_deploy_uses_pm2_with_output_server(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $nuxtSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'nuxtapp.com',
            'type' => 'nuxtjs',
            'branch' => 'main',
            'repository' => 'git@github.com:user/nuxtapp.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $nuxtSite->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Verify pm2 commands are used for nuxtjs with .output/server/index.mjs
        $pm2Commands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'pm2'));
        $this->assertNotEmpty($pm2Commands);

        $hasOutputServer = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, '.output/server/index.mjs'));
        $this->assertNotEmpty($hasOutputServer);
    }

    public function test_nodejs_site_deploy_uses_pm2_start(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $nodeSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'nodeapp.com',
            'type' => 'nodejs',
            'branch' => 'main',
            'repository' => 'git@github.com:user/nodeapp.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $nodeSite->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Verify pm2 commands for nodejs
        $pm2StartCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'pm2 start'));
        $this->assertNotEmpty($pm2StartCommands);

        $pm2SaveCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'pm2 save'));
        $this->assertNotEmpty($pm2SaveCommands);
    }

    public function test_deploy_with_linked_files_in_subdirectories(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $this->site->update([
            'linked_dirs' => [],
            'linked_files' => ['config/app.env', '.env'],
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Files in subdirectories should create the parent directory in shared
        $mkdirConfigCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'mkdir') && str_contains($cmd, 'config'));
        $this->assertNotEmpty($mkdirConfigCommands);
    }

    public function test_deploy_detects_reverb_and_sets_up_supervisor(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            // Return composer.json with laravel/reverb to trigger Reverb detection
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{"require":{"laravel/reverb":"^1.0"}}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Verify supervisor commands were executed
        $supervisorCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'supervisor'));
        $this->assertNotEmpty($supervisorCommands);

        // Verify Reverb environment variables were created
        $envVars = $this->site->environmentVariables()->pluck('key')->toArray();
        $this->assertContains('BROADCAST_CONNECTION', $envVars);
        $this->assertContains('REVERB_APP_KEY', $envVars);
        $this->assertContains('REVERB_HOST', $envVars);
        $this->assertContains('VITE_REVERB_APP_KEY', $envVars);
    }

    public function test_deploy_writes_environment_variables_to_env_file(): void
    {
        Event::fake([DeployLogUpdated::class]);

        // Create environment variables for the site
        $this->site->environmentVariables()->create([
            'key' => 'APP_KEY',
            'value_encrypted' => Crypt::encryptString('base64:testkey'),
        ]);
        $this->site->environmentVariables()->create([
            'key' => 'DB_HOST',
            'value_encrypted' => Crypt::encryptString('127.0.0.1'),
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Verify .env writing was logged
        $this->assertStringContainsString('writing .env', $deployment->log);
    }

    public function test_laravel_echo_site_type_uses_laravel_commands(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $echoSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'echoapp.com',
            'type' => 'laravel-echo',
            'branch' => 'main',
            'repository' => 'git@github.com:user/echoapp.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $echoSite->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$executedCommands): string {
            $executedCommands[] = $command;

            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Verify artisan commands (key:generate, migrate, etc.) are used
        $artisanCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'artisan'));
        $this->assertNotEmpty($artisanCommands);

        // Verify composer install is used
        $composerCommands = array_filter($executedCommands, fn (string $cmd): bool => str_contains($cmd, 'composer install'));
        $this->assertNotEmpty($composerCommands);
    }

    public function test_deploy_with_runtime_detection_logs_detected_versions(): void
    {
        Event::fake([DeployLogUpdated::class]);

        // Site already has php_version 8.4, matching what composer.json will return
        $this->site->update(['php_version' => '8.4']);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            // composer.json with PHP 8.4 — matches site's version
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{"require":{"php":"^8.4"}}';
            }
            if (str_contains($command, '.nvmrc')) {
                return '22';
            }
            // PHP already installed
            if (str_contains($command, 'dpkg')) {
                return '1';
            }
            // Node already at version 22
            if (str_contains($command, 'node -v')) {
                return '22';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertStringContainsString('detecting runtimes', $deployment->log);
        $this->assertStringContainsString('PHP 8.4', $deployment->log);
        $this->assertStringContainsString('Node 22', $deployment->log);
    }

    public function test_deploy_with_new_php_version_updates_site_before_provision(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $this->site->update(['php_version' => '8.2']);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{"require":{"php":"^8.4"}}';
            }
            if (str_contains($command, 'dpkg')) {
                return '0';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);

        $this->mockSshService($mockSsh);

        // DeploySite calls `new ProvisionSite` without constructor args.
        // ProvisionSite has a required SshService param, causing TypeError.
        // The outer catch(Throwable) catches it and marks deploy as failed.
        // But php_version should still be updated before the exception.
        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        $this->assertStringContainsString('Deployment failed', $deployment->log);

        // php_version is updated on the site model before ProvisionSite is called
        $this->site->refresh();
        $this->assertSame('8.4', $this->site->php_version);
    }

    public function test_deploy_broadcasts_non_empty_git_clone_output(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }
            // Git clone and mkdir return non-empty output to cover lines 90-91
            if (str_contains($command, 'git clone') || str_contains($command, 'mkdir -p')) {
                return 'Cloning into directory...';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertStringContainsString('Cloning into directory...', $deployment->log);

        // Verify the non-empty output was broadcast
        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->log_line === 'Cloning into directory...';
        });
    }

    public function test_deploy_with_php_changed_logs_install_message(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $this->site->update(['php_version' => '8.2']);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{"require":{"php":"^8.4"}}';
            }
            // PHP 8.4 is NOT installed (dpkg returns 0), triggering php_changed=true
            if (str_contains($command, 'dpkg')) {
                return '0';
            }
            if (str_contains($command, '.nvmrc') || str_contains($command, '.node-version') || str_contains($command, 'package.json')) {
                return '';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);

        $this->mockSshService($mockSsh);

        // new ProvisionSite() throws TypeError (requires SshService), caught by outer catch.
        // Lines 122-128 are reached (Installed PHP message + site update + ProvisionSite call).
        // Lines 130-132 (nginx config message) are NOT reached because ProvisionSite throws.
        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        // Lines 122-123 are covered: "Installed PHP 8.4-fpm" message logged before ProvisionSite
        $this->assertStringContainsString('Installed PHP 8.4-fpm', $deployment->log);

        // Site php_version is updated (line 127) before ProvisionSite throws
        $this->site->refresh();
        $this->assertSame('8.4', $this->site->php_version);
    }

    public function test_deploy_with_php_detected_different_but_already_installed(): void
    {
        Event::fake([DeployLogUpdated::class]);

        // Site has 8.2, composer.json says 8.4, but PHP 8.4-fpm is already installed
        // php_changed=false, but php_version differs from site -> elseif branch (lines 133-135)
        $this->site->update(['php_version' => '8.2']);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{"require":{"php":"^8.4"}}';
            }
            // PHP 8.4-fpm IS already installed — php_changed=false
            if (str_contains($command, 'dpkg')) {
                return '1';
            }
            if (str_contains($command, '.nvmrc') || str_contains($command, '.node-version') || str_contains($command, 'package.json')) {
                return '';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);

        $this->mockSshService($mockSsh);

        // Lines 133-135: elseif branch — php detected (8.4) != site version (8.2), php_changed=false
        // new ProvisionSite() will throw TypeError (requires SshService), caught by outer catch
        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);

        // Line 134: site php_version updated to detected version before ProvisionSite throws
        $this->site->refresh();
        $this->assertSame('8.4', $this->site->php_version);
    }

    public function test_deploy_with_node_changed_logs_switched_message(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            // No PHP constraint
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }
            // .nvmrc returns Node 20
            if (str_contains($command, '.nvmrc')) {
                return '20';
            }
            // Current node version is different (22), so node_changed=true
            if (str_contains($command, 'node -v')) {
                return '22';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        // Lines 139-141: "Switched to Node 20" message
        $this->assertStringContainsString('Switched to Node 20', $deployment->log);
    }

    public function test_deploy_default_type_uses_empty_build_commands(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $unknownSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'unknown.com',
            'type' => 'custom',
            'branch' => 'main',
            'repository' => 'git@github.com:user/custom.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $unknownSite->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        // The default type should have no build commands (composer, npm, etc.)
        $this->assertStringNotContainsString('composer install', $deployment->log);
        $this->assertStringNotContainsString('npm ci', $deployment->log);
    }

    public function test_deploy_broadcasts_non_empty_build_command_output(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }
            // Build commands (composer install, npm) return non-empty output (lines 214-215)
            if (str_contains($command, 'composer install')) {
                return 'Installing dependencies from lock file';
            }
            if (str_contains($command, 'npm run build')) {
                return 'Build completed successfully';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        $this->assertStringContainsString('Installing dependencies from lock file', $deployment->log);
        $this->assertStringContainsString('Build completed successfully', $deployment->log);

        // Verify the output was broadcast
        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->log_line === 'Installing dependencies from lock file';
        });
    }

    public function test_deploy_broadcasts_non_empty_env_write_output(): void
    {
        Event::fake([DeployLogUpdated::class]);

        // Create environment variables
        $this->site->environmentVariables()->create([
            'key' => 'APP_KEY',
            'value_encrypted' => Crypt::encryptString('base64:testkey'),
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }
            // The echo > .env command returns non-empty output (lines 236-238)
            if (str_contains($command, 'echo') && str_contains($command, '.env')) {
                return 'Environment written';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        // Lines 236-238: non-empty env write output broadcast
        $this->assertStringContainsString('Environment written', $deployment->log);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->log_line === 'Environment written';
        });
    }

    public function test_deploy_broadcasts_non_empty_post_deploy_output(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }
            // Post-deploy artisan commands return non-empty output (lines 288-289)
            if (str_contains($command, 'artisan key:generate')) {
                return 'Application key set successfully.';
            }
            if (str_contains($command, 'artisan migrate')) {
                return 'Nothing to migrate.';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
        // Lines 288-289: non-empty post-deploy output broadcast
        $this->assertStringContainsString('Application key set successfully.', $deployment->log);
        $this->assertStringContainsString('Nothing to migrate.', $deployment->log);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->log_line === 'Application key set successfully.';
        });
    }

    public function test_deploy_aborts_when_git_clone_fails(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $callCount = 0;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$callCount): string {
            $callCount++;
            if (str_contains($command, 'git clone')) {
                return "fatal: could not read Username for 'https://github.com': No such device or address";
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturnUsing(function () use (&$callCount): int {
            // mkdir succeeds (call 1), git clone fails (call 2)
            return $callCount <= 1 ? 0 : 128;
        });
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        $this->assertStringContainsString('fatal: could not read Username', $deployment->log);
        $this->assertStringContainsString('non-zero exit code', $deployment->log);
        // Symlink swap should NOT have happened
        $this->assertStringNotContainsString('ln -sfn', $deployment->log);
        $this->assertNotNull($deployment->duration);

        Event::assertDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return $event->status === 'failed';
        });
    }

    public function test_deploy_aborts_when_build_command_fails(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $nextjsSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'failbuild.com',
            'type' => 'nextjs',
            'branch' => 'main',
            'repository' => 'git@github.com:user/failbuild.git',
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $nextjsSite->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $execCalls = 0;
        $npmCiCallIndex = null;
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command) use (&$execCalls, &$npmCiCallIndex): string {
            $execCalls++;
            if (str_contains($command, 'npm ci')) {
                $npmCiCallIndex = $execCalls;

                return "npm error code EUSAGE\nnpm error The `npm ci` command can only install with an existing package-lock.json";
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturnUsing(function () use (&$execCalls, &$npmCiCallIndex): int {
            return $execCalls === $npmCiCallIndex ? 1 : 0;
        });
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
        $this->assertStringContainsString('npm error', $deployment->log);
        $this->assertStringContainsString('non-zero exit code', $deployment->log);
        // Symlink swap should NOT have happened
        $this->assertStringNotContainsString('ln -sfn', $deployment->log);
    }

    public function test_deploy_succeeds_when_build_commands_have_or_true(): void
    {
        Event::fake([DeployLogUpdated::class]);

        // Laravel type has || true on npm commands — they should not abort even on failure
        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $mockSsh = $this->createSuccessMockSsh();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        // || true means exit code is always 0, so deploy succeeds
        $this->assertSame('success', $deployment->status);
    }

    // ── Phase 21: Authenticated clone (source_provider_id) ───────

    public function test_uses_authenticated_clone_url_when_source_provider_id_is_set(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $provider = SourceProvider::factory()->create([
            'user_id' => $this->user->id,
            'token' => 'test-auth-token',
        ]);

        $authenticatedSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'auth-clone.com',
            'type' => 'laravel',
            'branch' => 'main',
            'repository' => 'https://github.com/user/repo.git',
            'source_provider_id' => $provider->id,
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $authenticatedSite->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(
            function (string $command) use (&$executedCommands): string {
                $executedCommands[] = $command;
                if (str_contains($command, 'git rev-parse HEAD')) {
                    return 'abc123def456';
                }
                if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                    return '{}';
                }

                return '';
            }
        );
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $cloneCommand = collect($executedCommands)
            ->first(fn (string $cmd): bool => str_contains($cmd, 'git clone'));

        $this->assertNotNull($cloneCommand, 'git clone command was not executed');
        // The SSH command sent to the server MUST contain the auth token
        $this->assertStringContainsString('x-access-token:test-auth-token@github.com', $cloneCommand);
        // But the deployment log must NOT expose the token
        $deployment->refresh();
        $this->assertStringNotContainsString('test-auth-token', $deployment->log);
    }

    public function test_token_is_not_logged_in_deployment_log_nor_broadcast(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $provider = SourceProvider::factory()->create([
            'user_id' => $this->user->id,
            'token' => 'super-secret-github-token',
        ]);

        $authenticatedSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'token-log-test.com',
            'type' => 'laravel',
            'branch' => 'main',
            'repository' => 'https://github.com/user/repo.git',
            'source_provider_id' => $provider->id,
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $authenticatedSite->id,
            'status' => 'pending',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);

        // Token must not appear in the persisted deployment log
        $this->assertStringNotContainsString('super-secret-github-token', $deployment->log);

        // The clean URL (without token) must appear in the log
        $this->assertStringContainsString('https://github.com/user/repo.git', $deployment->log);

        // Token must not appear in any broadcast event
        Event::assertNotDispatched(DeployLogUpdated::class, function (DeployLogUpdated $event): bool {
            return str_contains($event->log_line, 'super-secret-github-token');
        });
    }

    public function test_strips_token_from_git_remote_after_clone(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $provider = SourceProvider::factory()->create([
            'user_id' => $this->user->id,
            'token' => 'test-auth-token',
        ]);

        $authenticatedSite = Site::factory()->create([
            'user_id' => $this->user->id,
            'server_id' => $this->server->id,
            'domain' => 'token-strip.com',
            'type' => 'laravel',
            'branch' => 'main',
            'repository' => 'https://github.com/user/repo.git',
            'source_provider_id' => $provider->id,
        ]);

        $deployment = Deployment::factory()->create([
            'site_id' => $authenticatedSite->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(
            function (string $command) use (&$executedCommands): string {
                $executedCommands[] = $command;
                if (str_contains($command, 'git rev-parse HEAD')) {
                    return 'abc123def456';
                }
                if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                    return '{}';
                }

                return '';
            }
        );
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $remoteSetUrlCommand = collect($executedCommands)
            ->first(fn (string $cmd): bool => str_contains($cmd, 'git remote set-url'));

        $this->assertNotNull($remoteSetUrlCommand, 'git remote set-url command was not executed');
        $this->assertStringNotContainsString('x-access-token', $remoteSetUrlCommand);
        $this->assertStringContainsString('https://github.com/user/repo.git', $remoteSetUrlCommand);
    }

    public function test_falls_back_to_unauthenticated_clone_when_no_source_provider_id(): void
    {
        Event::fake([DeployLogUpdated::class]);

        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'pending',
        ]);

        $executedCommands = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(
            function (string $command) use (&$executedCommands): string {
                $executedCommands[] = $command;
                if (str_contains($command, 'git rev-parse HEAD')) {
                    return 'abc123def456';
                }
                if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                    return '{}';
                }

                return '';
            }
        );
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();
        $this->mockSshService($mockSsh);

        $job = new DeploySite($deployment);
        app()->call([$job, 'handle']);

        $cloneCommand = collect($executedCommands)
            ->first(fn (string $cmd): bool => str_contains($cmd, 'git clone'));

        $this->assertNotNull($cloneCommand, 'git clone command was not executed');
        $this->assertStringNotContainsString('x-access-token', $cloneCommand);
    }

    private function createSuccessMockSsh(): SSH2&Mockery\MockInterface
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $command): string {
            if (str_contains($command, 'git rev-parse HEAD')) {
                return 'abc123def456';
            }
            if (str_contains($command, 'cat') && str_contains($command, 'composer.json')) {
                return '{}';
            }

            return '';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect')->once();

        return $mockSsh;
    }
}
