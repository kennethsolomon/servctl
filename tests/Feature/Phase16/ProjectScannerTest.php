<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Actions\ScanProject;
use App\DTOs\DeploymentPlan;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

final class ProjectScannerTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tempDir = sys_get_temp_dir() . '/servctl_test_' . uniqid();
        mkdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        parent::tearDown();
        if (is_dir($this->tempDir)) {
            File::deleteDirectory($this->tempDir);
        }
    }

    public function test_it_detects_laravel_from_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('laravel', $plan->projectType);
    }

    public function test_it_detects_nextjs_from_package_json(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'dependencies' => ['next' => '^14.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('nextjs', $plan->projectType);
    }

    public function test_it_detects_nuxtjs_from_package_json(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'dependencies' => ['nuxt' => '^3.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('nuxtjs', $plan->projectType);
    }

    public function test_it_detects_nodejs_from_package_json_without_next_or_nuxt(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'dependencies' => ['express' => '^4.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('nodejs', $plan->projectType);
    }

    public function test_it_detects_wordpress_from_wp_config_sample(): void
    {
        file_put_contents($this->tempDir . '/wp-config-sample.php', '<?php // WordPress config');

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('wordpress', $plan->projectType);
    }

    public function test_it_detects_static_from_index_html(): void
    {
        file_put_contents($this->tempDir . '/index.html', '<!DOCTYPE html><html></html>');

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('static', $plan->projectType);
    }

    public function test_it_falls_back_to_static_for_unrecognized_project(): void
    {
        file_put_contents($this->tempDir . '/README.md', '# My Project');

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('static', $plan->projectType);
    }

    public function test_it_detects_php_version_caret_from_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '^8.4',
                'laravel/framework' => '^11.0',
            ],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('8.4', $plan->phpVersion);
    }

    public function test_it_detects_php_version_gte_from_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '>=8.1',
                'laravel/framework' => '^10.0',
            ],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('8.1', $plan->phpVersion);
    }

    public function test_it_detects_node_version_from_nvmrc(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'dependencies' => ['next' => '^14.0'],
        ]));
        file_put_contents($this->tempDir . '/.nvmrc', '20.11.0');

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('20.11.0', $plan->nodeVersion);
    }

    public function test_it_detects_node_version_from_node_version_file(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'dependencies' => ['next' => '^14.0'],
        ]));
        file_put_contents($this->tempDir . '/.node-version', '18.20.0');

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertSame('18.20.0', $plan->nodeVersion);
    }

    public function test_it_detects_node_version_from_package_json_engines(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'engines' => ['node' => '>=20.0.0'],
            'dependencies' => ['next' => '^14.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertNotNull($plan->nodeVersion);
    }

    public function test_it_detects_php_extension_gd_from_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '^8.2',
                'ext-gd' => '*',
                'laravel/framework' => '^11.0',
            ],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('gd', $plan->phpExtensions);
    }

    public function test_it_detects_php_extension_redis_from_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '^8.2',
                'ext-redis' => '*',
                'laravel/framework' => '^11.0',
            ],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('redis', $plan->phpExtensions);
    }

    public function test_it_detects_redis_requirement_from_predis_in_composer_json(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => [
                'php' => '^8.2',
                'predis/predis' => '^2.0',
                'laravel/framework' => '^11.0',
            ],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('redis', $plan->services);
    }

    public function test_it_detects_mysql_from_env_example(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));
        file_put_contents($this->tempDir . '/.env.example', "DB_CONNECTION=mysql\nDB_HOST=127.0.0.1\n");

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('mysql', $plan->services);
    }

    public function test_it_detects_postgresql_from_env_example(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));
        file_put_contents($this->tempDir . '/.env.example', "DB_CONNECTION=pgsql\nDB_HOST=127.0.0.1\n");

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('postgresql', $plan->services);
    }

    public function test_it_returns_required_env_vars_from_env_example(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));
        file_put_contents($this->tempDir . '/.env.example', "APP_NAME=\nDB_PASSWORD=\n");

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertArrayHasKey('APP_NAME', $plan->requiredEnvVars);
        $this->assertArrayHasKey('DB_PASSWORD', $plan->requiredEnvVars);
    }

    public function test_it_auto_populates_env_vars_with_defaults(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));
        file_put_contents($this->tempDir . '/.env.example', "APP_ENV=production\nAPP_DEBUG=false\n");

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertArrayHasKey('APP_ENV', $plan->defaultEnvVars);
        $this->assertSame('production', $plan->defaultEnvVars['APP_ENV']);
    }

    public function test_it_detects_composer_build_command_when_composer_json_exists(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('composer install --no-dev --optimize-autoloader', $plan->buildCommands);
    }

    public function test_it_detects_npm_build_command_when_package_json_has_build_script(): void
    {
        file_put_contents($this->tempDir . '/package.json', json_encode([
            'scripts' => ['build' => 'vite build'],
            'dependencies' => ['next' => '^14.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertContains('npm run build', $plan->buildCommands);
    }

    public function test_it_returns_deployment_plan_dto(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
    }

    public function test_deployment_plan_to_array_is_serializable(): void
    {
        file_put_contents($this->tempDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));

        $plan = (new ScanProject())->execute($this->tempDir);
        $array = $plan->toArray();

        $this->assertIsArray($array);
        $encoded = json_encode($array);
        $this->assertIsString($encoded);
        $this->assertJson($encoded);
    }

    public function test_it_cleans_up_temp_directory_after_scan(): void
    {
        $scanDir = sys_get_temp_dir() . '/servctl_scan_' . uniqid();
        mkdir($scanDir);
        file_put_contents($scanDir . '/composer.json', json_encode([
            'require' => ['laravel/framework' => '^11.0'],
        ]));

        (new ScanProject())->execute($scanDir);

        $this->assertDirectoryDoesNotExist($scanDir);
    }
}
