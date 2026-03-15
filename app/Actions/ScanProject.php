<?php

declare(strict_types=1);

namespace App\Actions;

use App\DTOs\DeploymentPlan;
use Illuminate\Support\Facades\File;

final class ScanProject
{
    public function execute(string $directory): DeploymentPlan
    {
        try {
            return $this->scan($directory);
        } finally {
            if (is_dir($directory)) {
                File::deleteDirectory($directory);
            }
        }
    }

    private function scan(string $dir): DeploymentPlan
    {
        $composerJson = $this->readJson($dir.'/composer.json');
        $packageJson = $this->readJson($dir.'/package.json');

        $projectType = $this->detectProjectType($dir, $composerJson, $packageJson);
        $framework = $this->frameworkDisplayName($projectType);
        $phpVersion = $this->detectPhpVersion($composerJson);
        $nodeVersion = $this->detectNodeVersion($dir, $packageJson);
        $phpExtensions = $this->detectPhpExtensions($composerJson);
        $services = $this->detectServices($composerJson, $dir);
        [$requiredEnvVars, $defaultEnvVars] = $this->parseEnvExample($dir);
        $buildCommands = $this->detectBuildCommands($composerJson, $packageJson, $projectType);

        return new DeploymentPlan(
            framework: $framework,
            siteType: $projectType,
            projectType: $projectType,
            phpVersion: $phpVersion,
            nodeVersion: $nodeVersion,
            phpExtensions: $phpExtensions,
            services: $services,
            requiredEnvVars: $requiredEnvVars,
            defaultEnvVars: $defaultEnvVars,
            buildCommands: $buildCommands,
        );
    }

    /**
     * @param  array<string, mixed>|null  $composer
     * @param  array<string, mixed>|null  $package
     */
    private function detectProjectType(string $dir, ?array $composer, ?array $package): string
    {
        // WordPress: has wp-config-sample.php
        if (file_exists($dir.'/wp-config-sample.php')) {
            return 'wordpress';
        }

        // Laravel: requires laravel/framework
        /** @var array<string, mixed> $composerRequire */
        $composerRequire = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        if (isset($composerRequire['laravel/framework'])) {
            return 'laravel';
        }

        // Next.js: has next dependency
        /** @var array<string, mixed> $packageDeps */
        $packageDeps = is_array($package['dependencies'] ?? null) ? $package['dependencies'] : [];
        /** @var array<string, mixed> $packageDevDeps */
        $packageDevDeps = is_array($package['devDependencies'] ?? null) ? $package['devDependencies'] : [];
        if (isset($packageDeps['next']) || isset($packageDevDeps['next'])) {
            return 'nextjs';
        }

        // Nuxt.js: has nuxt dependency
        if (isset($packageDeps['nuxt']) || isset($packageDevDeps['nuxt'])) {
            return 'nuxtjs';
        }

        // Generic Node: has package.json
        if ($package !== null) {
            return 'nodejs';
        }

        // Static: has index.html
        if (file_exists($dir.'/index.html')) {
            return 'static';
        }

        return 'static';
    }

    private function frameworkDisplayName(string $type): string
    {
        return match ($type) {
            'laravel' => 'Laravel',
            'wordpress' => 'WordPress',
            'nextjs' => 'Next.js',
            'nuxtjs' => 'Nuxt.js',
            'nodejs' => 'Node.js',
            'static' => 'Static Site',
            default => 'Unknown',
        };
    }

    /** @param array<string, mixed>|null $composer */
    private function detectPhpVersion(?array $composer): ?string
    {
        /** @var array<string, mixed> $require */
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];
        $constraint = $require['php'] ?? null;

        if (! is_string($constraint)) {
            return null;
        }

        // Take first constraint from OR list
        $constraint = trim(explode('||', $constraint)[0]);

        // Extract major.minor version number
        if (preg_match('/(\d+\.\d+)/', $constraint, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /** @param array<string, mixed>|null $package */
    private function detectNodeVersion(string $dir, ?array $package): ?string
    {
        // Check .nvmrc first
        if (file_exists($dir.'/.nvmrc')) {
            $content = trim((string) file_get_contents($dir.'/.nvmrc'));
            if ($content !== '') {
                return ltrim($content, 'v');
            }
        }

        // Check .node-version
        if (file_exists($dir.'/.node-version')) {
            $content = trim((string) file_get_contents($dir.'/.node-version'));
            if ($content !== '') {
                return ltrim($content, 'v');
            }
        }

        // Check package.json engines.node
        /** @var array<string, mixed> $engines */
        $engines = is_array($package['engines'] ?? null) ? $package['engines'] : [];
        $constraint = $engines['node'] ?? null;

        if (is_string($constraint) && preg_match('/(\d+[\.\d]*)/', $constraint, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * @param  array<string, mixed>|null  $composer
     * @return string[]
     */
    private function detectPhpExtensions(?array $composer): array
    {
        if ($composer === null) {
            return [];
        }

        $extensions = [];
        /** @var array<string, mixed> $require */
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];

        foreach (array_keys($require) as $package) {
            if (str_starts_with((string) $package, 'ext-')) {
                $extensions[] = substr((string) $package, 4);
            }
        }

        return $extensions;
    }

    /**
     * @param  array<string, mixed>|null  $composer
     * @return string[]
     */
    private function detectServices(?array $composer, string $dir): array
    {
        $services = [];
        /** @var array<string, mixed> $require */
        $require = is_array($composer['require'] ?? null) ? $composer['require'] : [];

        // Redis via predis or phpredis
        if (isset($require['predis/predis']) || isset($require['ext-redis'])) {
            $services[] = 'redis';
        }

        // WordPress always needs MySQL
        if (file_exists($dir.'/wp-config-sample.php')) {
            $services[] = 'mysql';

            return $services;
        }

        // Detect DB from .env.example
        $envContent = @file_get_contents($dir.'/.env.example');

        if ($envContent !== false) {
            if (preg_match('/^DB_CONNECTION\s*=\s*mysql/m', $envContent)) {
                $services[] = 'mysql';
            } elseif (preg_match('/^DB_CONNECTION\s*=\s*pgsql/m', $envContent)) {
                $services[] = 'postgresql';
            } elseif (isset($require['doctrine/dbal'])) {
                $services[] = 'mysql';
            }
        }

        return $services;
    }

    /**
     * @return array{array<string, string>, array<string, string>}
     */
    private function parseEnvExample(string $dir): array
    {
        $required = [];
        $defaults = [];

        $path = $dir.'/.env.example';

        if (! file_exists($path)) {
            return [$required, $defaults];
        }

        $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

        if ($lines === false) {
            return [$required, $defaults];
        }

        foreach ($lines as $line) {
            $line = trim($line);

            // Skip comments
            if (str_starts_with($line, '#')) {
                continue;
            }

            $eqPos = strpos($line, '=');

            if ($eqPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $eqPos));
            $value = trim(substr($line, $eqPos + 1));

            // Strip inline comments
            if (($commentPos = strpos($value, ' #')) !== false) {
                $value = trim(substr($value, 0, $commentPos));
            }

            if ($key === '') {
                continue;
            }

            if ($value === '' || in_array(strtolower($value), ['null', 'your-key-here', 'changeme', 'secret'], true)) {
                $required[$key] = $value;
            } else {
                $defaults[$key] = $value;
            }
        }

        return [$required, $defaults];
    }

    /**
     * @param  array<string, mixed>|null  $composer
     * @param  array<string, mixed>|null  $package
     * @return string[]
     */
    private function detectBuildCommands(?array $composer, ?array $package, string $projectType): array
    {
        $commands = [];

        if ($composer !== null) {
            $commands[] = 'composer install --no-dev --optimize-autoloader';
        }

        if ($package !== null) {
            $commands[] = 'npm ci';
        }

        /** @var array<string, mixed> $scripts */
        $scripts = is_array($package['scripts'] ?? null) ? $package['scripts'] : [];
        if (isset($scripts['build'])) {
            $commands[] = 'npm run build';
        }

        if ($projectType === 'laravel') {
            $commands[] = 'php artisan migrate --force';
            $commands[] = 'php artisan config:cache';
            $commands[] = 'php artisan route:cache';
            $commands[] = 'php artisan view:cache';
        }

        return $commands;
    }

    /** @return array<string, mixed>|null */
    private function readJson(string $path): ?array
    {
        if (! file_exists($path)) {
            return null;
        }

        $content = file_get_contents($path);

        if ($content === false) {
            return null;
        }

        $data = json_decode($content, true);

        if (! is_array($data)) {
            return null;
        }

        /** @var array<string, mixed> $data */
        return $data;
    }
}
