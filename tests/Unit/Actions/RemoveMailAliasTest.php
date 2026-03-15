<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\RemoveMailAlias;
use App\Models\MailAlias;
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

final class RemoveMailAliasTest extends TestCase
{
    use RefreshDatabase;

    private function createMailAliasWithSshKey(): array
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

        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        return [$server, $mailAlias];
    }

    public function test_it_removes_mail_alias_via_ssh(): void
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

        [, $mailAlias] = $this->createMailAliasWithSshKey();

        app(RemoveMailAlias::class)->execute($mailAlias);

        $sedCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'sed -i'));
        $this->assertCount(1, $sedCommands);

        $postmapCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'postmap'));
        $this->assertCount(1, $postmapCalls);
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
        ]);

        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        app(RemoveMailAlias::class)->execute($mailAlias);

        $this->assertTrue(true);
    }

    public function test_it_returns_silently_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        [, $mailAlias] = $this->createMailAliasWithSshKey();

        app(RemoveMailAlias::class)->execute($mailAlias);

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
            ->with('Failed to remove mail alias from server', Mockery::type('array'));

        [, $mailAlias] = $this->createMailAliasWithSshKey();

        app(RemoveMailAlias::class)->execute($mailAlias);
    }
}
