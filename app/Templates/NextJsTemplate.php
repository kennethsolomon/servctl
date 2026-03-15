<?php

declare(strict_types=1);

namespace App\Templates;

final class NextJsTemplate extends AppTemplate
{
    public function slug(): string
    {
        return 'nextjs';
    }

    public function name(): string
    {
        return 'Next.js';
    }

    public function siteType(): string
    {
        return 'nextjs';
    }

    public function description(): string
    {
        return 'React framework for production with SSR, SSG, and API routes.';
    }

    public function version(): string
    {
        return '15.x';
    }

    public function requirements(): array
    {
        return ['Node 18+'];
    }

    public function icon(): string
    {
        return 'nextjs';
    }
}
