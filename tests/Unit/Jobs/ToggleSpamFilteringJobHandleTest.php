<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\DisableSpamFiltering;
use App\Actions\EnableSpamFiltering;
use App\Jobs\ToggleSpamFilteringJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class ToggleSpamFilteringJobHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    private MailDomain $mailDomain;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
        $this->mailDomain = MailDomain::create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);
    }

    public function test_handle_calls_enable_action_when_enable_is_true(): void
    {
        $mockEnable = Mockery::mock(EnableSpamFiltering::class);
        $mockEnable->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $this->mailDomain->id))
            ->once();

        $mockDisable = Mockery::mock(DisableSpamFiltering::class);
        $mockDisable->shouldNotReceive('execute');

        $this->instance(EnableSpamFiltering::class, $mockEnable);
        $this->instance(DisableSpamFiltering::class, $mockDisable);

        $job = new ToggleSpamFilteringJob($this->mailDomain, true);
        app()->call([$job, 'handle']);
    }

    public function test_handle_calls_disable_action_when_enable_is_false(): void
    {
        $mockEnable = Mockery::mock(EnableSpamFiltering::class);
        $mockEnable->shouldNotReceive('execute');

        $mockDisable = Mockery::mock(DisableSpamFiltering::class);
        $mockDisable->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $this->mailDomain->id))
            ->once();

        $this->instance(EnableSpamFiltering::class, $mockEnable);
        $this->instance(DisableSpamFiltering::class, $mockDisable);

        $job = new ToggleSpamFilteringJob($this->mailDomain, false);
        app()->call([$job, 'handle']);
    }
}
