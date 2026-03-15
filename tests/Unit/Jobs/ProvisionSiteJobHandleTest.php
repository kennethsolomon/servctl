<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\ProvisionSite;
use App\Jobs\ProvisionSiteJob;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class ProvisionSiteJobHandleTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_calls_provision_site_action(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
        ]);

        $mockAction = Mockery::mock(ProvisionSite::class);
        $mockAction->shouldReceive('execute')
            ->with(Mockery::on(fn (Site $s) => $s->id === $site->id))
            ->once();

        $this->instance(ProvisionSite::class, $mockAction);

        $job = new ProvisionSiteJob($site);
        app()->call([$job, 'handle']);
    }
}
