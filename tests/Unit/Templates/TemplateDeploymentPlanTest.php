<?php

declare(strict_types=1);

namespace Tests\Unit\Templates;

use App\DTOs\DeploymentPlan;
use App\Templates\LaravelTemplate;
use App\Templates\NextJsTemplate;
use App\Templates\NuxtJsTemplate;
use App\Templates\StaticTemplate;
use App\Templates\WordPressTemplate;
use Tests\TestCase;

final class TemplateDeploymentPlanTest extends TestCase
{
    public function test_laravel_template_returns_correct_deployment_plan(): void
    {
        $template = new LaravelTemplate;
        $plan = $template->toDeploymentPlan();

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
        $this->assertSame('Laravel', $plan->framework);
        $this->assertSame('laravel', $plan->siteType);
        $this->assertSame('laravel', $plan->projectType);
        $this->assertSame('8.2', $plan->phpVersion);
        $this->assertNull($plan->nodeVersion);
        $this->assertContains('mysql', $plan->services);
        $this->assertContains('composer install --no-dev --optimize-autoloader', $plan->buildCommands);
        $this->assertContains('php artisan migrate --force', $plan->buildCommands);
    }

    public function test_nextjs_template_returns_correct_deployment_plan(): void
    {
        $template = new NextJsTemplate;
        $plan = $template->toDeploymentPlan();

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
        $this->assertSame('Next.js', $plan->framework);
        $this->assertSame('nextjs', $plan->siteType);
        $this->assertSame('nextjs', $plan->projectType);
        $this->assertNull($plan->phpVersion);
        $this->assertSame('18', $plan->nodeVersion);
        $this->assertEmpty($plan->services);
        $this->assertContains('npm ci', $plan->buildCommands);
        $this->assertContains('npm run build', $plan->buildCommands);
    }

    public function test_nuxtjs_template_returns_correct_deployment_plan(): void
    {
        $template = new NuxtJsTemplate;
        $plan = $template->toDeploymentPlan();

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
        $this->assertSame('Nuxt.js', $plan->framework);
        $this->assertSame('nuxtjs', $plan->siteType);
        $this->assertSame('nuxtjs', $plan->projectType);
        $this->assertNull($plan->phpVersion);
        $this->assertSame('18', $plan->nodeVersion);
        $this->assertEmpty($plan->services);
        $this->assertContains('npm ci', $plan->buildCommands);
        $this->assertContains('npm run build', $plan->buildCommands);
    }

    public function test_wordpress_template_returns_correct_deployment_plan(): void
    {
        $template = new WordPressTemplate;
        $plan = $template->toDeploymentPlan();

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
        $this->assertSame('WordPress', $plan->framework);
        $this->assertSame('wordpress', $plan->siteType);
        $this->assertSame('wordpress', $plan->projectType);
        $this->assertSame('8.0', $plan->phpVersion);
        $this->assertNull($plan->nodeVersion);
        $this->assertContains('mysql', $plan->services);
        $this->assertEmpty($plan->buildCommands);
    }

    public function test_static_template_returns_correct_deployment_plan(): void
    {
        $template = new StaticTemplate;
        $plan = $template->toDeploymentPlan();

        $this->assertInstanceOf(DeploymentPlan::class, $plan);
        $this->assertSame('Static Site', $plan->framework);
        $this->assertSame('static', $plan->siteType);
        $this->assertSame('static', $plan->projectType);
        $this->assertNull($plan->phpVersion);
        $this->assertNull($plan->nodeVersion);
        $this->assertEmpty($plan->services);
        $this->assertEmpty($plan->buildCommands);
    }

    public function test_deployment_plan_to_array_includes_all_fields(): void
    {
        $template = new NextJsTemplate;
        $plan = $template->toDeploymentPlan();
        $array = $plan->toArray();

        $this->assertArrayHasKey('framework', $array);
        $this->assertArrayHasKey('siteType', $array);
        $this->assertArrayHasKey('projectType', $array);
        $this->assertArrayHasKey('phpVersion', $array);
        $this->assertArrayHasKey('nodeVersion', $array);
        $this->assertArrayHasKey('services', $array);
        $this->assertArrayHasKey('buildCommands', $array);
        $this->assertSame('Next.js', $array['framework']);
        $this->assertSame('nextjs', $array['siteType']);
    }
}
