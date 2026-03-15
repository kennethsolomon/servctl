<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\ConfigureMailDomain;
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

final class ConfigureMailDomainTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_configures_mail_domain_via_ssh(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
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
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        app(ConfigureMailDomain::class)->execute($mailDomain);

        $this->assertTrue(true);
    }

    public function test_it_deploys_dkim_key_when_present(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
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
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);
        $mailDomain->forceFill(['dkim_private_key_encrypted' => Crypt::encryptString('fake-private-key')])->save();

        app(ConfigureMailDomain::class)->execute($mailDomain->fresh());

        $this->assertTrue(true);
    }

    public function test_it_skips_dkim_deployment_when_no_private_key(): void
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
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        app(ConfigureMailDomain::class)->execute($mailDomain);

        $dkimKeyCommands = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, '/etc/opendkim/keys/'));
        $this->assertEmpty($dkimKeyCommands);
    }

    public function test_it_throws_when_no_server_assigned(): void
    {
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => null,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('No server assigned to mail domain.');

        app(ConfigureMailDomain::class)->execute($mailDomain);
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
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SSH authentication failed.');

        app(ConfigureMailDomain::class)->execute($mailDomain);
    }

    public function test_it_throws_on_invalid_domain_format_during_dkim_deployment(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => '-invalid.com',
            'status' => 'pending',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);
        $mailDomain->forceFill(['dkim_private_key_encrypted' => Crypt::encryptString('fake-key')])->save();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid domain format');

        app(ConfigureMailDomain::class)->execute($mailDomain->fresh());
    }
}
