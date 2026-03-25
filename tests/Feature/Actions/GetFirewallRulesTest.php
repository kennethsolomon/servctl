<?php

declare(strict_types=1);

namespace Tests\Feature\Actions;

use App\Actions\GetFirewallRules;
use App\Models\Server;
use App\Models\User;
use App\Services\SshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class GetFirewallRulesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_parses_active_ufw_output(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $ufwOutput = <<<'EOT'
Status: active

     To                         Action      From
     --                         ------      ----
[ 1] 22/tcp                     ALLOW IN    Anywhere
[ 2] 80/tcp                     ALLOW IN    Anywhere
[ 3] 443/tcp                    ALLOW IN    Anywhere
[ 4] 3306/tcp                   DENY IN     192.168.1.0/24
EOT;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn($ufwOutput);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(GetFirewallRules::class);
        $result = $action->handle($server);

        $this->assertNotNull($result);
        $this->assertEquals('active', $result['status']);
        $this->assertCount(4, $result['rules']);
        $this->assertEquals(1, $result['rules'][0]['number']);
        $this->assertEquals('22/tcp', $result['rules'][0]['to']);
        $this->assertEquals('ALLOW IN', $result['rules'][0]['action']);
        $this->assertEquals('Anywhere', $result['rules'][0]['from']);
        $this->assertEquals('DENY IN', $result['rules'][3]['action']);
        $this->assertEquals('192.168.1.0/24', $result['rules'][3]['from']);
    }

    public function test_it_parses_inactive_ufw(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn('Status: inactive');
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(GetFirewallRules::class);
        $result = $action->handle($server);

        $this->assertNotNull($result);
        $this->assertEquals('inactive', $result['status']);
        $this->assertCount(0, $result['rules']);
    }

    public function test_it_returns_null_on_ssh_failure(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $this->mock(SshService::class, function ($mock): void {
            $mock->shouldReceive('connectToServer')->andReturn(null);
        });

        $action = app(GetFirewallRules::class);
        $result = $action->handle($server);

        $this->assertNull($result);
    }

    public function test_it_handles_empty_rule_set(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'status' => 'active']);

        $ufwOutput = <<<'EOT'
Status: active

     To                         Action      From
     --                         ------      ----
EOT;

        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->once()->andReturn($ufwOutput);
        $mockSsh->shouldReceive('disconnect');

        $this->mock(SshService::class, function ($mock) use ($mockSsh): void {
            $mock->shouldReceive('connectToServer')->andReturn($mockSsh);
        });

        $action = app(GetFirewallRules::class);
        $result = $action->handle($server);

        $this->assertNotNull($result);
        $this->assertEquals('active', $result['status']);
        $this->assertCount(0, $result['rules']);
    }
}
