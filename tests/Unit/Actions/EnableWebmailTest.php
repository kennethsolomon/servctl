<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\EnableWebmail;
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

final class EnableWebmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_enables_webmail_via_ssh(): void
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

        app(EnableWebmail::class)->execute($mailDomain);

        // Should install roundcube
        $installCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'roundcube'));
        $this->assertNotEmpty($installCalls);

        // Should create nginx vhost
        $nginxCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'nginx'));
        $this->assertNotEmpty($nginxCalls);

        // Should request SSL cert
        $certbotCalls = array_filter($execCalls, fn (string $cmd) => str_contains($cmd, 'certbot'));
        $this->assertNotEmpty($certbotCalls);
    }

    public function test_it_generates_and_stores_des_key(): void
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
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $this->assertNull($mailDomain->webmail_des_key_encrypted);

        app(EnableWebmail::class)->execute($mailDomain);

        $fresh = $mailDomain->fresh();
        $this->assertNotNull($fresh->webmail_des_key_encrypted);

        // des_key should be 24 hex chars (12 bytes)
        $desKey = Crypt::decryptString($fresh->webmail_des_key_encrypted);
        $this->assertEquals(24, strlen($desKey));
    }

    public function test_it_reuses_existing_des_key(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');
        $mockSsh->shouldReceive('disconnect')->once();

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $server = Server::factory()->create();
        $user = User::factory()->create();
        $existingKey = 'abcdef1234567890abcdef12';
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'test.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);
        $mailDomain->forceFill(['webmail_des_key_encrypted' => Crypt::encryptString($existingKey)])->save();

        app(EnableWebmail::class)->execute($mailDomain->fresh());

        $desKey = Crypt::decryptString($mailDomain->fresh()->webmail_des_key_encrypted);
        $this->assertEquals($existingKey, $desKey);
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

        app(EnableWebmail::class)->execute($mailDomain);
    }

    public function test_it_throws_on_invalid_domain_format(): void
    {
        $server = Server::factory()->create();
        $user = User::factory()->create();
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => '-invalid.com',
            'status' => 'active',
            'mail_mode' => 'standard',
            'dkim_key' => 'testkey',
        ]);

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Invalid domain format');

        app(EnableWebmail::class)->execute($mailDomain);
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

        app(EnableWebmail::class)->execute($mailDomain);
    }
}
