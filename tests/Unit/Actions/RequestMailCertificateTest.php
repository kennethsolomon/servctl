<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\RequestMailCertificate;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class RequestMailCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_requests_ssl_certificate_via_certbot(): void
    {
        $execCalls = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) use (&$execCalls) {
            $execCalls[] = $cmd;

            if (str_contains($cmd, 'test -f')) {
                return 'yes';
            }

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

        app(RequestMailCertificate::class)->execute($mailDomain);

        $certbotCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'certbot'));
        $this->assertNotEmpty($certbotCalls);

        // Should update postfix and dovecot SSL config
        $postconfCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'postconf'));
        $this->assertCount(2, $postconfCalls);
    }

    public function test_it_falls_back_to_nginx_plugin_when_cert_not_found(): void
    {
        $execCalls = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) use (&$execCalls) {
            $execCalls[] = $cmd;

            if (str_contains($cmd, 'test -f')) {
                return 'no';
            }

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

        app(RequestMailCertificate::class)->execute($mailDomain);

        // Should have two certbot calls (standalone + nginx fallback)
        $certbotCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'certbot'));
        $this->assertCount(2, $certbotCalls);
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

        app(RequestMailCertificate::class)->execute($mailDomain);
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

        app(RequestMailCertificate::class)->execute($mailDomain);
    }

    public function test_it_restarts_postfix_and_dovecot_after_cert_installation(): void
    {
        $execCalls = [];
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturnUsing(function (string $cmd) use (&$execCalls) {
            $execCalls[] = $cmd;

            if (str_contains($cmd, 'test -f')) {
                return 'yes';
            }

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

        app(RequestMailCertificate::class)->execute($mailDomain);

        $restartCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'systemctl restart postfix dovecot'));
        $this->assertCount(1, $restartCalls);
    }
}
