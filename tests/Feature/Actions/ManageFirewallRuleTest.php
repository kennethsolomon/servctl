<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\ManageFirewallRule;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class ManageFirewallRuleTest extends TestCase
{
    use RefreshDatabase;

    public function test_add_rule_builds_correct_tcp_command(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Rule added';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->addRule($server, 8080, 'tcp', 'allow');

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('ufw allow 8080/tcp', $executedCommand);
    }

    public function test_add_rule_with_source_ip(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Rule added';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->addRule($server, 3306, 'tcp', 'allow', '10.0.0.1');

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('from', $executedCommand);
        $this->assertStringContainsString('10.0.0.1', $executedCommand);
    }

    public function test_add_deny_rule(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Rule added';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->addRule($server, 25, 'tcp', 'deny');

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('ufw deny 25/tcp', $executedCommand);
    }

    public function test_add_rule_both_protocols(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Rule added';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->addRule($server, 53, 'both', 'allow');

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('ufw allow 53', $executedCommand);
        $this->assertStringNotContainsString('proto', $executedCommand);
    }

    public function test_delete_rule_uses_force_flag(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Rule deleted';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->deleteRule($server, 3);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('--force delete', $executedCommand);
    }

    public function test_toggle_enable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Firewall is active';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->toggle($server, true);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('ufw enable', $executedCommand);
    }

    public function test_toggle_disable(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $executedCommand = '';
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturnUsing(function (string $cmd) use (&$executedCommand) {
            $executedCommand = $cmd;

            return 'Firewall stopped';
        });
        $mockSsh->shouldReceive('getExitStatus')->andReturn(0);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->toggle($server, false);

        $this->assertTrue($result['success']);
        $this->assertStringContainsString('ufw disable', $executedCommand);
    }

    public function test_ssh_failure_returns_error(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $action = app(ManageFirewallRule::class);
        $result = $action->addRule($server, 80, 'tcp', 'allow');

        $this->assertFalse($result['success']);
        $this->assertStringContainsString('SSH connection failed', $result['output']);
    }
}
