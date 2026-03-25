<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Events\DeployLogUpdated;
use App\Jobs\DeploySite;
use App\Models\Deployment;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DeploySitePhaseBroadcastTest extends TestCase
{
    use RefreshDatabase;

    private function makeDeployment(string $type = 'laravel'): Deployment
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'domain' => 'phasetest.com',
            'type' => $type,
            'branch' => 'main',
            'repository' => 'git@github.com:user/repo.git',
        ]);

        return Deployment::factory()->create([
            'site_id' => $site->id,
            'status' => 'pending',
        ]);
    }

    private function mockSuccessSsh(): void
    {
        $ssh = Mockery::mock(SSH2::class);
        $ssh->shouldReceive('exec')->andReturn('');
        $ssh->shouldReceive('getExitStatus')->andReturn(0);
        $ssh->shouldReceive('disconnect');

        $sshService = Mockery::mock(SshService::class);
        $sshService->shouldReceive('connectToServer')->andReturn($ssh);
        $this->instance(SshService::class, $sshService); // @phpstan-ignore argument.unresolvableType, method.unresolvableReturnType
    }

    /** @return array<int, string> */
    private function dispatchedPhases(): array
    {
        /** @var array<int, array<int, DeployLogUpdated>> $dispatched */
        $dispatched = Event::dispatched(DeployLogUpdated::class);

        return collect($dispatched)
            ->map(fn (array $args): ?string => $args[0]->phase)
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    public function test_deploy_broadcasts_clone_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'clone');
    }

    public function test_deploy_broadcasts_runtimes_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'runtimes');
    }

    public function test_deploy_broadcasts_build_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'build');
    }

    public function test_deploy_broadcasts_activate_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'activate');
    }

    public function test_deploy_broadcasts_migrate_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'migrate');
    }

    public function test_deploy_broadcasts_services_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'services');
    }

    public function test_deploy_broadcasts_health_phase(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        Event::assertDispatched(DeployLogUpdated::class, fn (DeployLogUpdated $e): bool => $e->phase === 'health');
    }

    public function test_deploy_broadcasts_all_seven_phases(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();

        app()->call([new DeploySite($this->makeDeployment()), 'handle']);

        $phases = $this->dispatchedPhases();

        foreach (['clone', 'runtimes', 'build', 'activate', 'migrate', 'services', 'health'] as $expected) {
            $this->assertContains($expected, $phases, "Expected phase '{$expected}' to be broadcast");
        }
    }

    public function test_phase_events_dispatched_on_correct_deployment_channel(): void
    {
        Event::fake([DeployLogUpdated::class]);
        $this->mockSuccessSsh();
        $deployment = $this->makeDeployment();

        app()->call([new DeploySite($deployment), 'handle']);

        Event::assertDispatched(
            DeployLogUpdated::class,
            fn (DeployLogUpdated $e): bool => $e->phase === 'clone' && $e->deployment_id === $deployment->id,
        );
    }
}
