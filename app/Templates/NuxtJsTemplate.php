<?php

declare(strict_types=1);

namespace App\Templates;

final class NuxtJsTemplate extends AppTemplate
{
    public function slug(): string
    {
        return 'nuxtjs';
    }

    public function name(): string
    {
        return 'Nuxt.js';
    }

    public function siteType(): string
    {
        return 'nuxtjs';
    }

    public function description(): string
    {
        return 'Vue.js framework with SSR, SSG, and file-based routing.';
    }

    public function version(): string
    {
        return '3.x';
    }

    public function requirements(): array
    {
        return ['Node 18+'];
    }

    public function icon(): string
    {
        return 'nuxtjs';
    }
}
