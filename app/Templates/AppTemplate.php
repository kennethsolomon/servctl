<?php

declare(strict_types=1);

namespace App\Templates;

use App\DTOs\DeploymentPlan;

abstract class AppTemplate
{
    abstract public function slug(): string;

    abstract public function name(): string;

    abstract public function siteType(): string;

    abstract public function description(): string;

    abstract public function version(): string;

    /**
     * @return string[]
     */
    abstract public function requirements(): array;

    abstract public function icon(): string;

    public function sourceType(): string
    {
        return 'repo';
    }

    public function sourceUrl(): ?string
    {
        return null;
    }

    /**
     * @return string[]
     */
    public function linkedDirs(): array
    {
        return [];
    }

    public function toDeploymentPlan(): DeploymentPlan
    {
        return new DeploymentPlan(
            framework: $this->name(),
            siteType: $this->siteType(),
            projectType: $this->siteType(),
            phpVersion: $this->parseVersion('PHP'),
            nodeVersion: $this->parseVersion('Node'),
            services: $this->parseServices(),
            buildCommands: $this->deriveBuildCommands(),
        );
    }

    private function parseVersion(string $runtime): ?string
    {
        foreach ($this->requirements() as $requirement) {
            if (str_starts_with($requirement, $runtime.' ')) {
                if (preg_match('/(\d+(?:\.\d+)?)/', $requirement, $matches)) {
                    return $matches[1];
                }
            }
        }

        return null;
    }

    /**
     * @return string[]
     */
    private function parseServices(): array
    {
        $services = [];

        foreach ($this->requirements() as $requirement) {
            $lower = strtolower($requirement);

            if ($lower === 'mysql') {
                $services[] = 'mysql';
            } elseif ($lower === 'postgresql') {
                $services[] = 'postgresql';
            } elseif ($lower === 'redis') {
                $services[] = 'redis';
            }
        }

        return $services;
    }

    /**
     * @return string[]
     */
    private function deriveBuildCommands(): array
    {
        return match ($this->siteType()) {
            'laravel' => [
                'composer install --no-dev --optimize-autoloader',
                'php artisan migrate --force',
                'php artisan config:cache',
                'php artisan route:cache',
                'php artisan view:cache',
            ],
            'nextjs', 'nuxtjs' => [
                'npm ci',
                'npm run build',
            ],
            default => [],
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'slug' => $this->slug(),
            'name' => $this->name(),
            'description' => $this->description(),
            'version' => $this->version(),
            'siteType' => $this->siteType(),
            'requirements' => $this->requirements(),
            'icon' => $this->icon(),
            'sourceType' => $this->sourceType(),
            'sourceUrl' => $this->sourceUrl(),
            'linkedDirs' => $this->linkedDirs(),
        ];
    }
}
