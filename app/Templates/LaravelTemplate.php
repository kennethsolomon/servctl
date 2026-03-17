<?php

declare(strict_types=1);

namespace App\Templates;

final class LaravelTemplate extends AppTemplate
{
    public function slug(): string
    {
        return 'laravel';
    }

    public function name(): string
    {
        return 'Laravel';
    }

    public function siteType(): string
    {
        return 'laravel';
    }

    public function description(): string
    {
        return 'Scaffold a fresh Laravel application with the default starter kit.';
    }

    public function version(): string
    {
        return '12.x';
    }

    public function requirements(): array
    {
        return ['PHP 8.2+', 'Composer', 'MySQL'];
    }

    public function icon(): string
    {
        return 'laravel';
    }

    public function linkedDirs(): array
    {
        return ['storage/app/public', 'storage/logs'];
    }
}
