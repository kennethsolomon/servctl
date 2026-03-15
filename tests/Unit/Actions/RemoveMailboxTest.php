<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\RemoveMailbox;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\ServerSshKey;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RemoveMailboxTest extends TestCase
{
    use RefreshDatabase;

    private function createMailboxWithSshKey(): array
    {
        $server = Server::factory()->create();
        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-rsa AAAA...',
            'private_key_encrypted' => Crypt::encryptString('fake-private-key'),
            'fingerprint' => 'aa:bb:cc:dd',
        ]);

        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@test.com',
            'password_encrypted' => Crypt::encryptString('password123'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        return [$server, $mailbox];
    }

    public function test_it_removes_mailbox_via_ssh(): void
    {
        $execCalls = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) use (&$execCalls) {
            $execCalls[] = $cmd;

            return '';
        });
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        [, $mailbox] = $this->createMailboxWithSshKey();

        app(RemoveMailbox::class)->execute($mailbox);

        // Should remove from dovecot users, postfix virtual_mailboxes, and maildir
        $sedCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'sed -i'));
        $this->assertCount(2, $sedCommands);

        $rmCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'rm -rf'));
        $this->assertCount(1, $rmCommands);
    }

    public function test_it_returns_silently_when_no_ssh_key(): void
    {
        $server = Server::factory()->create();
        // No SSH key created for this server
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@test.com',
            'password_encrypted' => Crypt::encryptString('password123'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        // Should not throw, just return
        app(RemoveMailbox::class)->execute($mailbox);

        $this->assertTrue(true);
    }

    public function test_it_returns_silently_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        [, $mailbox] = $this->createMailboxWithSshKey();

        // Should not throw — RemoveMailbox catches failures gracefully
        app(RemoveMailbox::class)->execute($mailbox);

        $this->assertTrue(true);
    }

    public function test_it_logs_warning_on_exception(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andThrow(new \RuntimeException('SSH failed'));
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        \Illuminate\Support\Facades\Log::shouldReceive('warning')
            ->once()
            ->with('Failed to remove mailbox from server', Mockery::type('array'));

        [, $mailbox] = $this->createMailboxWithSshKey();

        app(RemoveMailbox::class)->execute($mailbox);
    }
}
