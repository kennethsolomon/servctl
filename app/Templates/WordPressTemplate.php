<?php

declare(strict_types=1);

namespace App\Templates;

final class WordPressTemplate extends AppTemplate
{
    public function slug(): string
    {
        return 'wordpress';
    }

    public function name(): string
    {
        return 'WordPress';
    }

    public function siteType(): string
    {
        return 'wordpress';
    }

    public function description(): string
    {
        return 'The world\'s most popular CMS. Downloaded from wordpress.org — no Git repo needed.';
    }

    public function version(): string
    {
        return 'latest';
    }

    public function requirements(): array
    {
        return ['PHP 8.0+', 'MySQL'];
    }

    public function icon(): string
    {
        return 'wordpress';
    }

    public function sourceType(): string
    {
        return 'url';
    }

    public function sourceUrl(): ?string
    {
        return 'https://wordpress.org/latest.zip';
    }

    public function linkedDirs(): array
    {
        return ['wp-content/uploads'];
    }
}
