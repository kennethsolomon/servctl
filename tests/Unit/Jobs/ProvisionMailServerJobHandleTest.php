<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\ConfigureMailDomain;
use App\Actions\ProvisionMailServer;
use App\Jobs\ProvisionMailServerJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class ProvisionMailServerJobHandleTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private Server $server;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->server = Server::factory()->create(['user_id' => $this->user->id]);
    }

    public function test_handle_provisions_mail_server_and_configures_domain(): void
    {
        $mailDomain = MailDomain::create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'domain' => 'example.com',
            'status' => 'pending',
            'mail_server_provisioned' => false,
        ]);

        $mockProvision = Mockery::mock(ProvisionMailServer::class);
        $mockProvision->shouldReceive('execute')
            ->with(
                Mockery::on(fn (Server $s) => $s->id === $this->server->id),
                false,
            )
            ->once();

        $mockConfigure = Mockery::mock(ConfigureMailDomain::class);
        $mockConfigure->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $mailDomain->id))
            ->once();

        $this->instance(ProvisionMailServer::class, $mockProvision);
        $this->instance(ConfigureMailDomain::class, $mockConfigure);

        $job = new ProvisionMailServerJob($mailDomain);
        app()->call([$job, 'handle']);

        $mailDomain->refresh();
        $this->assertSame('active', $mailDomain->status);
        $this->assertTrue($mailDomain->mail_server_provisioned);
    }

    public function test_handle_skips_provision_when_already_provisioned(): void
    {
        $mailDomain = MailDomain::create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'domain' => 'example.com',
            'status' => 'pending',
            'mail_server_provisioned' => true,
        ]);

        $mockProvision = Mockery::mock(ProvisionMailServer::class);
        $mockProvision->shouldNotReceive('execute');

        $mockConfigure = Mockery::mock(ConfigureMailDomain::class);
        $mockConfigure->shouldReceive('execute')->once();

        $this->instance(ProvisionMailServer::class, $mockProvision);
        $this->instance(ConfigureMailDomain::class, $mockConfigure);

        $job = new ProvisionMailServerJob($mailDomain);
        app()->call([$job, 'handle']);

        $mailDomain->refresh();
        $this->assertSame('active', $mailDomain->status);
    }

    public function test_handle_fails_when_no_server_assigned(): void
    {
        $mailDomain = MailDomain::create([
            'server_id' => null,
            'user_id' => $this->user->id,
            'domain' => 'example.com',
            'status' => 'pending',
        ]);

        $mockProvision = Mockery::mock(ProvisionMailServer::class);
        $mockProvision->shouldNotReceive('execute');

        $mockConfigure = Mockery::mock(ConfigureMailDomain::class);
        $mockConfigure->shouldNotReceive('execute');

        $this->instance(ProvisionMailServer::class, $mockProvision);
        $this->instance(ConfigureMailDomain::class, $mockConfigure);

        $job = new ProvisionMailServerJob($mailDomain);
        app()->call([$job, 'handle']);

        $mailDomain->refresh();
        $this->assertSame('failed', $mailDomain->status);
        $this->assertSame('No server assigned.', $mailDomain->provisioning_log);
    }

    public function test_handle_sets_failed_status_on_exception(): void
    {
        $mailDomain = MailDomain::create([
            'server_id' => $this->server->id,
            'user_id' => $this->user->id,
            'domain' => 'example.com',
            'status' => 'pending',
            'mail_server_provisioned' => false,
        ]);

        $mockProvision = Mockery::mock(ProvisionMailServer::class);
        $mockProvision->shouldReceive('execute')
            ->once()
            ->andThrow(new RuntimeException('SSH failed'));

        $mockConfigure = Mockery::mock(ConfigureMailDomain::class);
        $mockConfigure->shouldNotReceive('execute');

        $this->instance(ProvisionMailServer::class, $mockProvision);
        $this->instance(ConfigureMailDomain::class, $mockConfigure);

        $job = new ProvisionMailServerJob($mailDomain);
        app()->call([$job, 'handle']);

        $mailDomain->refresh();
        $this->assertSame('failed', $mailDomain->status);
        $this->assertSame('Provisioning failed. Check server logs for details.', $mailDomain->provisioning_log);
    }
}
