<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\InstallRuntime;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class InstallRuntimeTest extends TestCase
{
    private InstallRuntime $action;

    protected function setUp(): void
    {
        parent::setUp();

        $this->action = new InstallRuntime;
    }

    // --- PHP installation ---

    public function test_installs_php_when_not_present(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        // dpkg check returns 0 (not installed)
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/dpkg.*php8\.3-fpm/'))
            ->andReturn('0');

        // Expect PPA, apt-get update, apt-get install, systemctl calls
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/add-apt-repository/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get update/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get install.*php8\.3/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl enable php8\.3-fpm/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl start php8\.3-fpm/'))
            ->andReturn('');

        $result = $this->action->install($mockSsh, '8.3', null);

        $this->assertTrue($result['php_installed']);
        $this->assertTrue($result['php_changed']);
        $this->assertFalse($result['node_installed']);
        $this->assertFalse($result['node_changed']);
    }

    public function test_php_already_installed_is_idempotent(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        // dpkg check returns 1 (already installed)
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/dpkg.*php8\.2-fpm/'))
            ->andReturn('1');

        // Only systemctl enable/start should be called
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl enable php8\.2-fpm/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl start php8\.2-fpm/'))
            ->andReturn('');

        $result = $this->action->install($mockSsh, '8.2', null);

        $this->assertTrue($result['php_installed']);
        $this->assertFalse($result['php_changed']);
    }

    // --- Node installation ---

    public function test_installs_node_when_not_present(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        // Node version check returns different major version
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/node -v/'))
            ->andReturn('18');

        // Install via NodeSource
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/nodesource.*setup_22/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get install.*nodejs/'))
            ->andReturn('');

        $result = $this->action->install($mockSsh, null, '22');

        $this->assertFalse($result['php_installed']);
        $this->assertFalse($result['php_changed']);
        $this->assertTrue($result['node_installed']);
        $this->assertTrue($result['node_changed']);
    }

    public function test_node_already_installed_is_idempotent(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        // Node version check returns matching version
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/node -v/'))
            ->andReturn('22');

        $result = $this->action->install($mockSsh, null, '22');

        $this->assertTrue($result['node_installed']);
        $this->assertFalse($result['node_changed']);
    }

    // --- Both runtimes ---

    public function test_installs_both_php_and_node(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        // PHP: not installed
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/dpkg.*php8\.4-fpm/'))
            ->andReturn('0');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/add-apt-repository/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get update/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get install.*php8\.4/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl enable php8\.4-fpm/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/systemctl start php8\.4-fpm/'))
            ->andReturn('');

        // Node: different version installed
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/node -v/'))
            ->andReturn('18');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/nodesource.*setup_20/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/apt-get install.*nodejs/'))
            ->andReturn('');

        $result = $this->action->install($mockSsh, '8.4', '20');

        $this->assertTrue($result['php_installed']);
        $this->assertTrue($result['php_changed']);
        $this->assertTrue($result['node_installed']);
        $this->assertTrue($result['node_changed']);
    }

    // --- No runtimes ---

    public function test_returns_defaults_when_no_versions_provided(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);

        $result = $this->action->install($mockSsh, null, null);

        $this->assertFalse($result['php_installed']);
        $this->assertFalse($result['php_changed']);
        $this->assertFalse($result['node_installed']);
        $this->assertFalse($result['node_changed']);
    }
}
