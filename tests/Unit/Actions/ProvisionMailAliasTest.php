<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ProvisionMailAlias;
use App\Models\MailAlias;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Tests\TestCase;

final class ProvisionMailAliasTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_provisions_mail_alias_via_ssh(): void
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

        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        app(ProvisionMailAlias::class)->execute($mailAlias);

        // Should have added alias and run postmap
        $postmapCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'postmap /etc/postfix/virtual_aliases'));
        $this->assertNotEmpty($postmapCalls);
    }

    public function test_it_returns_silently_when_no_server(): void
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

        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        // Should not throw, just return
        app(ProvisionMailAlias::class)->execute($mailAlias);

        $this->assertTrue(true);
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

        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@test.com',
            'destination' => 'admin@test.com',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SSH authentication failed.');

        app(ProvisionMailAlias::class)->execute($mailAlias);
    }
}
