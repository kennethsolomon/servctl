<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Actions\CheckSiteHealth;
use App\Actions\DownloadWordPress;
use App\Actions\InstallRuntime;
use App\Actions\ProvisionSite;
use App\Actions\ProvisionWordPressDatabase;
use App\Jobs\DeployWordPress;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DeployWordPressJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_calls_provision_wordpress_database_on_deploy(): void
    {
        Carbon::setTestNow(now());

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->andReturn(true);

        $this->mock(SshService::class)->shouldReceive('connectToServer')->andReturn($mockSsh);
        $this->mock(InstallRuntime::class)->shouldReceive('install')->andReturn([]);
        $this->mock(DownloadWordPress::class)->shouldReceive('execute')->andReturnNull();
        $this->mock(ProvisionWordPressDatabase::class)->shouldReceive('execute')->once()->andReturnNull();
        $this->mock(ProvisionSite::class)->shouldReceive('execute')->andReturnNull();
        $this->mock(CheckSiteHealth::class)->shouldReceive('execute')->andReturnNull();

        Http::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'type' => 'wordpress',
            'domain' => 'wordpress.example.com',
        ]);
        $deployment = Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'pending',
        ]);
        $deployment->load('site.server');

        $job = new DeployWordPress($deployment);
        /** @var SshService $sshService */
        $sshService = app(SshService::class);
        $job->handle($sshService);

        $this->assertDatabaseHas('deployments', [
            'id' => $deployment->id,
            'status' => 'success',
        ]);
    }

    public function test_it_marks_deployment_as_failed_when_ssh_unavailable(): void
    {
        Carbon::setTestNow(now());

        Http::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'type' => 'wordpress',
        ]);
        $deployment = Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'pending',
        ]);
        $deployment->load('site.server');

        // Use a real SshService — it will fail to connect because the server has no real SSH key
        $job = new DeployWordPress($deployment);
        $job->handle(new SshService);

        $this->assertDatabaseHas('deployments', [
            'id' => $deployment->id,
            'status' => 'failed',
        ]);
    }
}
