<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RollbackDeployment;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RollbackDeploymentHandleTest extends TestCase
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
            'domain' => 'example.com',
        ]);
    }

    private function mockSshService(?SSH2 $ssh): void
    {
        $mock = Mockery::mock(SshService::class);
        $mock->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $mock);
    }

    public function test_rollback_creates_symlink_on_success(): void
    {
        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'success',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/ln -sfn/'))
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RollbackDeployment($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('success', $deployment->status);
    }

    public function test_rollback_symlink_uses_correct_paths(): void
    {
        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'success',
        ]);

        $deploymentId = $deployment->id;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with("ln -sfn /home/deploy/'example.com'/releases/{$deploymentId} /home/deploy/'example.com'/current")
            ->once()
            ->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mockSshService($mockSsh);

        $job = new RollbackDeployment($deployment);
        app()->call([$job, 'handle']);
    }

    public function test_rollback_fails_when_ssh_returns_null(): void
    {
        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'success',
        ]);

        $this->mockSshService(null);

        $job = new RollbackDeployment($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
    }

    public function test_rollback_fails_on_exception(): void
    {
        $deployment = Deployment::factory()->create([
            'site_id' => $this->site->id,
            'status' => 'success',
        ]);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->andThrow(new \RuntimeException('Connection lost'));

        $this->mockSshService($mockSsh);

        $job = new RollbackDeployment($deployment);
        app()->call([$job, 'handle']);

        $deployment->refresh();
        $this->assertSame('failed', $deployment->status);
    }
}
