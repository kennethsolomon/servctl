<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\DisableWebmail;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class DisableWebmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_disables_webmail_via_ssh(): void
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

        app(DisableWebmail::class)->execute($mailDomain);

        // Should remove nginx vhost files
        $rmCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'rm -f') && str_contains($cmd, 'mail.test.com'));
        $this->assertNotEmpty($rmCalls);

        // Should reload nginx
        $nginxCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'nginx -t') && str_contains($cmd, 'systemctl reload nginx'));
        $this->assertNotEmpty($nginxCalls);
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

        app(DisableWebmail::class)->execute($mailDomain);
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

        app(DisableWebmail::class)->execute($mailDomain);
    }
}
