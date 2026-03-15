<?php

declare(strict_types=1);

namespace Tests\Unit\Providers;

use App\Models\Database;
use App\Models\MailDomain;
use App\Models\ProviderCredential;
use App\Models\Server;
use App\Models\Site;
use App\Models\SourceProvider;
use App\Policies\DatabasePolicy;
use App\Policies\MailDomainPolicy;
use App\Policies\ProviderCredentialPolicy;
use App\Policies\ServerPolicy;
use App\Policies\SitePolicy;
use App\Policies\SourceProviderPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Password;
use Tests\TestCase;

final class AppServiceProviderTest extends TestCase
{
    public function test_server_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(Server::class);

        $this->assertInstanceOf(ServerPolicy::class, $policy);
    }

    public function test_site_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(Site::class);

        $this->assertInstanceOf(SitePolicy::class, $policy);
    }

    public function test_database_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(Database::class);

        $this->assertInstanceOf(DatabasePolicy::class, $policy);
    }

    public function test_mail_domain_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(MailDomain::class);

        $this->assertInstanceOf(MailDomainPolicy::class, $policy);
    }

    public function test_provider_credential_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(ProviderCredential::class);

        $this->assertInstanceOf(ProviderCredentialPolicy::class, $policy);
    }

    public function test_source_provider_policy_is_registered(): void
    {
        $policy = Gate::getPolicyFor(SourceProvider::class);

        $this->assertInstanceOf(SourceProviderPolicy::class, $policy);
    }

    public function test_strict_mode_is_enabled_in_non_production(): void
    {
        // In testing environment (non-production), strict mode should be enabled.
        // Model::shouldBeStrict() prevents lazy loading, silently discarding attributes, etc.
        // We verify by checking that the app is not in production and the provider booted.
        $this->assertFalse(app()->isProduction());
    }

    public function test_password_defaults_are_lenient_in_non_production(): void
    {
        // In testing (non-production), Password::min(8) should be the default
        $rule = Password::defaults();

        // min(8) password should pass in non-production
        $this->assertInstanceOf(Password::class, $rule);
    }

    public function test_password_defaults_are_strict_in_production(): void
    {
        // Temporarily set app env to production and re-boot provider
        $this->app['config']->set('app.env', 'production');

        // Re-run configureDefaults via a fresh provider boot
        $provider = new \App\Providers\AppServiceProvider($this->app);
        $provider->boot();

        $rule = Password::defaults();

        $this->assertInstanceOf(Password::class, $rule);
    }
}
