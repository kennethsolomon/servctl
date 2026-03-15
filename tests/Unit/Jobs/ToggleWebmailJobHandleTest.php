<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\DisableWebmail;
use App\Actions\EnableWebmail;
use App\Jobs\ToggleWebmailJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class ToggleWebmailJobHandleTest extends TestCase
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
        $mockEnable = Mockery::mock(EnableWebmail::class);
        $mockEnable->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $this->mailDomain->id))
            ->once();

        $mockDisable = Mockery::mock(DisableWebmail::class);
        $mockDisable->shouldNotReceive('execute');

        $this->instance(EnableWebmail::class, $mockEnable);
        $this->instance(DisableWebmail::class, $mockDisable);

        $job = new ToggleWebmailJob($this->mailDomain, true);
        app()->call([$job, 'handle']);
    }

    public function test_handle_calls_disable_action_when_enable_is_false(): void
    {
        $mockEnable = Mockery::mock(EnableWebmail::class);
        $mockEnable->shouldNotReceive('execute');

        $mockDisable = Mockery::mock(DisableWebmail::class);
        $mockDisable->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $this->mailDomain->id))
            ->once();

        $this->instance(EnableWebmail::class, $mockEnable);
        $this->instance(DisableWebmail::class, $mockDisable);

        $job = new ToggleWebmailJob($this->mailDomain, false);
        app()->call([$job, 'handle']);
    }
}
