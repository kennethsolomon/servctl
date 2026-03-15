<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\RemoveMailDomain;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\ServerSshKey;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class RemoveMailDomainTest extends TestCase
{
    use RefreshDatabase;

    private function createMailDomainWithSshKey(array $overrides = []): array
    {
        $server = Server::factory()->create();
        ServerSshKey::create([
            'server_id' => $server->id,
            'public_key' => 'ssh-rsa AAAA...',
            'private_key_encrypted' => Crypt::encryptString('fake-private-key'),
            'fingerprint' => 'aa:bb:cc:dd',
        ]);

        $user = User::factory()->create();
        $mailDomain = MailDomain::create(array_merge([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
            'mail_server_provisioned' => true,
        ], $overrides));

        return [$server, $mailDomain];
    }

    public function test_it_removes_mail_domain_via_ssh(): void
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

        [, $mailDomain] = $this->createMailDomainWithSshKey();

        app(RemoveMailDomain::class)->execute($mailDomain);

        // Should remove from virtual_domains, virtual_mailboxes, virtual_aliases, dovecot users, dkim keys
        $sedCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'sed -i'));
        $this->assertGreaterThanOrEqual(7, count($sedCommands));

        // Should reload services
        $reloadCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'systemctl reload'));
        $this->assertNotEmpty($reloadCommands);
    }

    public function test_it_returns_silently_when_no_ssh_key(): void
    {
        $server = Server::factory()->create();
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
            'mail_server_provisioned' => true,
        ]);

        app(RemoveMailDomain::class)->execute($mailDomain);

        $this->assertTrue(true);
    }

    public function test_it_returns_silently_when_mail_server_not_provisioned(): void
    {
        [, $mailDomain] = $this->createMailDomainWithSshKey(['mail_server_provisioned' => false]);

        app(RemoveMailDomain::class)->execute($mailDomain);

        $this->assertTrue(true);
    }

    public function test_it_returns_silently_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        [, $mailDomain] = $this->createMailDomainWithSshKey();

        app(RemoveMailDomain::class)->execute($mailDomain);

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

        Log::shouldReceive('warning')
            ->once()
            ->with('Failed to remove mail domain from server', Mockery::type('array'));

        [, $mailDomain] = $this->createMailDomainWithSshKey();

        app(RemoveMailDomain::class)->execute($mailDomain);
    }
}
