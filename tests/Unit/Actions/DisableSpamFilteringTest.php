<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\DisableSpamFiltering;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class DisableSpamFilteringTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_disables_spam_filtering_via_ssh(): void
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

        app(DisableSpamFiltering::class)->execute($mailDomain);

        // Should stop and disable rspamd
        $stopCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'systemctl stop rspamd'));
        $this->assertNotEmpty($stopCalls);

        $disableCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'systemctl disable rspamd'));
        $this->assertNotEmpty($disableCalls);

        // Should restore postfix milters to opendkim only
        $milterCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'smtpd_milters') && str_contains($cmd, 'inet:localhost:8891'));
        $this->assertNotEmpty($milterCalls);
    }

    public function test_it_throws_when_no_server_assigned(): void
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

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No server assigned to mail domain.');

        app(DisableSpamFiltering::class)->execute($mailDomain);
    }

    public function test_it_throws_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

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

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SSH authentication failed.');

        app(DisableSpamFiltering::class)->execute($mailDomain);
    }

    public function test_it_reloads_postfix_after_disabling(): void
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

        app(DisableSpamFiltering::class)->execute($mailDomain);

        $reloadCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'systemctl reload postfix'));
        $this->assertNotEmpty($reloadCalls);
    }
}
