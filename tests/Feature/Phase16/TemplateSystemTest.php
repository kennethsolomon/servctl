<?php

declare(strict_types=1);

namespace Tests\Feature\Phase16;

use App\Templates\AppTemplate;
use App\Templates\LaravelTemplate;
use App\Templates\NextJsTemplate;
use App\Templates\NuxtJsTemplate;
use App\Templates\StaticTemplate;
use App\Templates\TemplateRegistry;
use App\Templates\WordPressTemplate;
use Tests\TestCase;

final class TemplateSystemTest extends TestCase
{
    public function test_it_returns_all_five_templates(): void
    {
        $templates = TemplateRegistry::all();

        $this->assertCount(5, $templates);
    }

    public function test_it_returns_templates_as_app_template_instances(): void
    {
        $templates = TemplateRegistry::all();

        foreach ($templates as $template) {
            $this->assertInstanceOf(AppTemplate::class, $template);
        }
    }

    public function test_it_finds_wordpress_template_by_slug(): void
    {
        $template = TemplateRegistry::find('wordpress');

        $this->assertInstanceOf(WordPressTemplate::class, $template);
    }

    public function test_it_finds_laravel_template_by_slug(): void
    {
        $template = TemplateRegistry::find('laravel');

        $this->assertInstanceOf(LaravelTemplate::class, $template);
    }

    public function test_it_returns_null_for_nonexistent_slug(): void
    {
        $template = TemplateRegistry::find('nonexistent');

        $this->assertNull($template);
    }

    public function test_wordpress_template_has_correct_slug(): void
    {
        $template = new WordPressTemplate();

        $this->assertSame('wordpress', $template->slug());
    }

    public function test_wordpress_template_has_correct_site_type(): void
    {
        $template = new WordPressTemplate();

        $this->assertSame('wordpress', $template->siteType());
    }

    public function test_wordpress_template_has_correct_name(): void
    {
        $template = new WordPressTemplate();

        $this->assertSame('WordPress', $template->name());
    }

    public function test_wordpress_template_source_type_is_url(): void
    {
        $template = new WordPressTemplate();

        $this->assertSame('url', $template->sourceType());
    }

    public function test_wordpress_template_source_url_points_to_wordpress_org(): void
    {
        $template = new WordPressTemplate();

        $this->assertStringContainsString('wordpress.org', $template->sourceUrl());
    }

    public function test_wordpress_template_linked_dirs_includes_uploads(): void
    {
        $template = new WordPressTemplate();

        $this->assertContains('wp-content/uploads', $template->linkedDirs());
    }

    public function test_laravel_template_has_correct_slug(): void
    {
        $template = new LaravelTemplate();

        $this->assertSame('laravel', $template->slug());
    }

    public function test_laravel_template_has_correct_site_type(): void
    {
        $template = new LaravelTemplate();

        $this->assertSame('laravel', $template->siteType());
    }

    public function test_laravel_template_source_type_is_repo(): void
    {
        $template = new LaravelTemplate();

        $this->assertSame('repo', $template->sourceType());
    }

    public function test_nextjs_template_has_correct_slug(): void
    {
        $template = new NextJsTemplate();

        $this->assertSame('nextjs', $template->slug());
    }

    public function test_nextjs_template_has_correct_site_type(): void
    {
        $template = new NextJsTemplate();

        $this->assertSame('nextjs', $template->siteType());
    }

    public function test_nuxtjs_template_has_correct_slug(): void
    {
        $template = new NuxtJsTemplate();

        $this->assertSame('nuxtjs', $template->slug());
    }

    public function test_nuxtjs_template_has_correct_site_type(): void
    {
        $template = new NuxtJsTemplate();

        $this->assertSame('nuxtjs', $template->siteType());
    }

    public function test_static_template_has_correct_slug(): void
    {
        $template = new StaticTemplate();

        $this->assertSame('static', $template->slug());
    }

    public function test_static_template_has_correct_site_type(): void
    {
        $template = new StaticTemplate();

        $this->assertSame('static', $template->siteType());
    }

    public function test_each_template_has_non_empty_name(): void
    {
        foreach (TemplateRegistry::all() as $template) {
            $this->assertNotEmpty($template->name(), "Template {$template->slug()} has empty name");
        }
    }

    public function test_each_template_has_non_empty_description(): void
    {
        foreach (TemplateRegistry::all() as $template) {
            $this->assertNotEmpty($template->description(), "Template {$template->slug()} has empty description");
        }
    }

    public function test_each_template_has_non_empty_version(): void
    {
        foreach (TemplateRegistry::all() as $template) {
            $this->assertNotEmpty($template->version(), "Template {$template->slug()} has empty version");
        }
    }

    public function test_to_array_includes_slug(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('slug', $template->toArray());
    }

    public function test_to_array_includes_name(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('name', $template->toArray());
    }

    public function test_to_array_includes_description(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('description', $template->toArray());
    }

    public function test_to_array_includes_version(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('version', $template->toArray());
    }

    public function test_to_array_includes_site_type(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('siteType', $template->toArray());
    }

    public function test_to_array_includes_requirements(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('requirements', $template->toArray());
    }

    public function test_to_array_includes_icon(): void
    {
        $template = new WordPressTemplate();

        $this->assertArrayHasKey('icon', $template->toArray());
    }

    public function test_all_returns_templates_with_expected_slugs(): void
    {
        $slugs = array_map(fn (AppTemplate $t) => $t->slug(), TemplateRegistry::all());

        $this->assertContains('wordpress', $slugs);
        $this->assertContains('laravel', $slugs);
        $this->assertContains('nextjs', $slugs);
        $this->assertContains('nuxtjs', $slugs);
        $this->assertContains('static', $slugs);
    }
}
