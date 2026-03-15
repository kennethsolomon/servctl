<?php

declare(strict_types=1);

namespace App\Templates;

final class StaticTemplate extends AppTemplate
{
    public function slug(): string
    {
        return 'static';
    }

    public function name(): string
    {
        return 'Static Site';
    }

    public function siteType(): string
    {
        return 'static';
    }

    public function description(): string
    {
        return 'Plain HTML, CSS, and JavaScript. Served directly by Nginx — no runtime needed.';
    }

    public function version(): string
    {
        return 'any';
    }

    public function requirements(): array
    {
        return ['Nginx'];
    }

    public function icon(): string
    {
        return 'static';
    }
}
