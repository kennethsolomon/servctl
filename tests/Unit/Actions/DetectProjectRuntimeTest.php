<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\DetectProjectRuntime;
use Mockery;
use phpseclib3\Net\SSH2;
use Tests\TestCase;

final class DetectProjectRuntimeTest extends TestCase
{
    private DetectProjectRuntime $action;

    protected function setUp(): void
    {
        parent::setUp();

        $this->action = new DetectProjectRuntime;
    }

    // --- PHP detection ---

    public function test_detects_php_version_from_composer_json_caret(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"^8.2"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.2', $result['php_version']);
        $this->assertNull($result['node_version']);
    }

    public function test_detects_php_version_from_tilde_constraint(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"~8.3.0"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.3', $result['php_version']);
    }

    public function test_detects_php_version_from_gte_constraint(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":">=8.1"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.1', $result['php_version']);
    }

    public function test_detects_php_version_from_wildcard_constraint(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"8.4.*"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.4', $result['php_version']);
    }

    public function test_detects_php_version_from_or_constraint_takes_first(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"^8.2 || ^8.3"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.2', $result['php_version']);
    }

    public function test_returns_null_php_version_when_no_composer_json(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['php_version']);
    }

    public function test_returns_null_php_version_when_composer_json_is_invalid_json(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('not valid json');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['php_version']);
    }

    public function test_returns_null_php_version_when_no_php_require(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"laravel/framework":"^11.0"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['php_version']);
    }

    public function test_returns_null_php_version_when_constraint_has_no_version_number(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"*"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['php_version']);
    }

    // --- Node detection ---

    public function test_detects_node_version_from_nvmrc(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('22');
        // .node-version and package.json should not be checked when .nvmrc is found

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('22', $result['node_version']);
    }

    public function test_detects_node_version_from_nvmrc_with_v_prefix(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('v20.11.0');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('20', $result['node_version']);
    }

    public function test_detects_node_version_from_node_version_file(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('18.17.0');
        // package.json should not be checked when .node-version is found

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('18', $result['node_version']);
    }

    public function test_detects_node_version_from_package_json_engines(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('{"engines":{"node":">=20.0.0"}}');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('20', $result['node_version']);
    }

    public function test_returns_null_node_version_when_no_files_found(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }

    public function test_returns_null_node_version_when_package_json_has_no_engines(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('{"name":"my-app","version":"1.0.0"}');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }

    public function test_returns_null_node_version_when_package_json_is_invalid(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('invalid json');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }

    public function test_returns_null_node_version_when_nvmrc_has_no_version(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('lts/*');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }

    // --- Both PHP + Node ---

    public function test_detects_both_php_and_node(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('{"require":{"php":"^8.4"}}');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('22');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertSame('8.4', $result['php_version']);
        $this->assertSame('22', $result['node_version']);
    }

    public function test_returns_null_for_both_when_nothing_found(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')->andReturn('');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['php_version']);
        $this->assertNull($result['node_version']);
    }

    public function test_returns_null_node_when_engines_node_has_no_digits(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('{"engines":{"node":"latest"}}');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }

    public function test_returns_null_node_when_engines_node_is_not_string(): void
    {
        $mockSsh = Mockery::mock(SSH2::class);
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*composer\.json/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.nvmrc/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*\.node-version/'))
            ->andReturn('');
        $mockSsh->shouldReceive('exec')
            ->with(Mockery::pattern('/cat.*package\.json/'))
            ->andReturn('{"engines":{"node":123}}');

        $result = $this->action->detect($mockSsh, '/path/to/release');

        $this->assertNull($result['node_version']);
    }
}
