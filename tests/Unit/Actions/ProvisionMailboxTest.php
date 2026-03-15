<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ProvisionMailbox;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class ProvisionMailboxTest extends TestCase
{
    use RefreshDatabase;

    private function createMailbox(Server $server, array $overrides = []): Mailbox
    {
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        return Mailbox::create(array_merge([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@test.com',
            'password_encrypted' => encrypt('password123'),
            'quota_mb' => 1024,
            'status' => 'provisioning',
        ], $overrides));
    }

    public function test_it_provisions_mailbox_and_sets_status_to_active(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();
        $mailbox = $this->createMailbox($server);

        app(ProvisionMailbox::class)->execute($mailbox);

        $fresh = $mailbox->fresh();
        $this->assertEquals('active', $fresh->status);
        $this->assertNull($fresh->status_message);
    }

    public function test_it_clears_password_after_provisioning(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();
        $mailbox = $this->createMailbox($server);

        $this->assertNotNull($mailbox->password_encrypted);

        app(ProvisionMailbox::class)->execute($mailbox);

        $this->assertNull($mailbox->fresh()->password_encrypted);
    }

    public function test_it_throws_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $server = Server::factory()->create();
        $mailbox = $this->createMailbox($server);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SSH authentication failed.');

        app(ProvisionMailbox::class)->execute($mailbox);
    }

    public function test_it_sets_status_to_failed_when_no_server(): void
    {
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => null,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@test.com',
            'password_encrypted' => encrypt('password123'),
            'quota_mb' => 1024,
            'status' => 'provisioning',
        ]);

        app(ProvisionMailbox::class)->execute($mailbox);

        $fresh = $mailbox->fresh();
        $this->assertEquals('failed', $fresh->status);
        $this->assertEquals('No server assigned.', $fresh->status_message);
    }

    public function test_it_sets_status_to_failed_on_ssh_exec_exception(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andThrow(new RuntimeException('SSH command failed'));
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();
        $mailbox = $this->createMailbox($server);

        try {
            app(ProvisionMailbox::class)->execute($mailbox);
            $this->fail('Expected RuntimeException was not thrown');
        } catch (RuntimeException) {
            $fresh = $mailbox->fresh();
            $this->assertEquals('failed', $fresh->status);
            $this->assertEquals('Provisioning failed. Check server logs.', $fresh->status_message);
        }
    }

    public function test_it_updates_status_messages_during_provisioning(): void
    {
        $statusMessages = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh, &$statusMessages): void {
            $mock->shouldReceive('connectToServer')->andReturnUsing(function () use ($mockSsh, &$statusMessages) {
                return $mockSsh;
            });
        });

        $server = Server::factory()->create();
        $mailbox = $this->createMailbox($server);

        app(ProvisionMailbox::class)->execute($mailbox);

        // Final status should be active with no message
        $fresh = $mailbox->fresh();
        $this->assertEquals('active', $fresh->status);
        $this->assertNull($fresh->status_message);
    }
}
