<?php

declare(strict_types=1);

namespace App\Templates;

final class TemplateRegistry
{
    /**
     * @return AppTemplate[]
     */
    public static function all(): array
    {
        return [
            new WordPressTemplate,
            new LaravelTemplate,
            new NextJsTemplate,
            new NuxtJsTemplate,
            new StaticTemplate,
        ];
    }

    public static function find(string $slug): ?AppTemplate
    {
        foreach (static::all() as $template) {
            if ($template->slug() === $slug) {
                return $template;
            }
        }

        return null;
    }
}
