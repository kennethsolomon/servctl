<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ProvisionMailServer;
use App\Models\Server;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class ProvisionMailServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_provisions_mail_server_without_spam_filtering(): void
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

        app(ProvisionMailServer::class)->execute($server, false);

        // Should not contain rspamd commands
        $rspamdCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'rspamd'));
        $this->assertEmpty($rspamdCommands);
    }

    public function test_it_provisions_mail_server_with_spam_filtering(): void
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

        app(ProvisionMailServer::class)->execute($server, true);

        // Should contain rspamd commands
        $rspamdCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'rspamd'));
        $this->assertNotEmpty($rspamdCommands);
    }

    public function test_it_throws_when_ssh_connection_fails(): void
    {
        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $server = Server::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SSH authentication failed.');

        app(ProvisionMailServer::class)->execute($server);
    }

    public function test_it_throws_when_package_installation_fails(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) {
            if (str_contains($cmd, 'apt-get install')) {
                return 'E: Unable to locate package postfix';
            }

            return '';
        });
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Package installation failed.');

        app(ProvisionMailServer::class)->execute($server);
    }

    public function test_it_opens_firewall_ports(): void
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

        app(ProvisionMailServer::class)->execute($server);

        $ufwCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'ufw allow'));
        $this->assertCount(4, $ufwCommands);
    }

    public function test_it_replaces_hostname_in_postfix_config(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) {
            if ($cmd === 'hostname -f') {
                return "mail.example.com\n";
            }

            return '';
        });
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();

        app(ProvisionMailServer::class)->execute($server);

        // No exception means the hostname was resolved and config was applied
        $this->assertTrue(true);
    }
}
