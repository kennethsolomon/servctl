<?php

declare(strict_types=1);

namespace Tests\Unit\Actions;

use App\Actions\SetupDefaultEnvVars;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Tests\TestCase;

final class SetupDefaultEnvVarsTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_creates_env_vars_for_laravel_site(): void
    {
        $site = Site::factory()->create(['type' => 'laravel', 'domain' => 'example.com']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertContains('APP_NAME', $keys);
        $this->assertContains('APP_ENV', $keys);
        $this->assertContains('APP_DEBUG', $keys);
        $this->assertContains('APP_URL', $keys);
        $this->assertContains('APP_KEY', $keys);
        $this->assertContains('LOG_CHANNEL', $keys);
        $this->assertContains('DB_CONNECTION', $keys);
        $this->assertCount(7, $keys);
    }

    public function test_laravel_env_vars_have_correct_values(): void
    {
        $site = Site::factory()->create(['type' => 'laravel', 'domain' => 'myapp.com']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');

        $this->assertEquals('myapp.com', Crypt::decryptString($vars['APP_NAME']));
        $this->assertEquals('production', Crypt::decryptString($vars['APP_ENV']));
        $this->assertEquals('false', Crypt::decryptString($vars['APP_DEBUG']));
        $this->assertEquals('https://myapp.com', Crypt::decryptString($vars['APP_URL']));
        $this->assertEquals('', Crypt::decryptString($vars['APP_KEY']));
        $this->assertEquals('stack', Crypt::decryptString($vars['LOG_CHANNEL']));
        $this->assertEquals('sqlite', Crypt::decryptString($vars['DB_CONNECTION']));
    }

    public function test_it_creates_env_vars_for_laravel_echo_site(): void
    {
        $site = Site::factory()->create(['type' => 'laravel-echo', 'domain' => 'echo.test']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertCount(7, $keys);
        $this->assertContains('APP_NAME', $keys);
    }

    public function test_it_creates_env_vars_for_nextjs_site(): void
    {
        $site = Site::factory()->create(['type' => 'nextjs']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertContains('NODE_ENV', $keys);
        $this->assertContains('PORT', $keys);
        $this->assertCount(2, $keys);

        $vars = $site->environmentVariables()->get()->pluck('value_encrypted', 'key');
        $this->assertEquals('production', Crypt::decryptString($vars['NODE_ENV']));
        $this->assertEquals('3000', Crypt::decryptString($vars['PORT']));
    }

    public function test_it_creates_env_vars_for_nuxtjs_site(): void
    {
        $site = Site::factory()->create(['type' => 'nuxtjs']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertContains('NODE_ENV', $keys);
        $this->assertContains('NUXT_PORT', $keys);
        $this->assertCount(2, $keys);
    }

    public function test_it_creates_env_vars_for_nodejs_site(): void
    {
        $site = Site::factory()->create(['type' => 'nodejs']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $keys = $site->environmentVariables()->pluck('key')->toArray();

        $this->assertContains('NODE_ENV', $keys);
        $this->assertContains('PORT', $keys);
        $this->assertCount(2, $keys);
    }

    public function test_it_creates_no_env_vars_for_static_site(): void
    {
        $site = Site::factory()->create(['type' => 'static']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $this->assertCount(0, $site->environmentVariables);
    }

    public function test_it_creates_no_env_vars_for_unknown_site_type(): void
    {
        $site = Site::factory()->create(['type' => 'unknown-type']);
        $action = new SetupDefaultEnvVars;

        $action->execute($site);

        $this->assertCount(0, $site->environmentVariables);
    }

    public function test_it_does_not_duplicate_existing_env_vars(): void
    {
        $site = Site::factory()->create(['type' => 'laravel', 'domain' => 'test.com']);

        // Pre-create an env var
        $site->environmentVariables()->create([
            'key' => 'APP_ENV',
            'value_encrypted' => Crypt::encryptString('staging'),
        ]);

        $action = new SetupDefaultEnvVars;
        $action->execute($site);

        // APP_ENV should still be 'staging', not overwritten
        $appEnv = $site->environmentVariables()->where('key', 'APP_ENV')->first();
        $this->assertEquals('staging', Crypt::decryptString($appEnv->value_encrypted));

        // Should have 7 total (6 new + 1 existing)
        $this->assertCount(7, $site->environmentVariables()->get());
    }
}
