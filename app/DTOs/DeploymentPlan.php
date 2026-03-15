<?php

declare(strict_types=1);

namespace App\DTOs;

final readonly class DeploymentPlan
{
    /**
     * @param  string[]  $phpExtensions
     * @param  string[]  $services
     * @param  array<string, string>  $requiredEnvVars
     * @param  array<string, string>  $defaultEnvVars
     * @param  array<string, mixed>[]  $runtimeRequirements
     * @param  array<string, mixed>[]  $extensionRequirements
     * @param  array<string, mixed>[]  $serviceRequirements
     * @param  array<string, mixed>[]  $environmentVariables
     * @param  array<string, mixed>[]  $actionItems
     * @param  string[]  $warnings
     * @param  string[]  $buildCommands
     */
    public function __construct(
        public string $framework = '',
        public string $siteType = '',
        public string $projectType = '',
        public ?string $phpVersion = null,
        public ?string $nodeVersion = null,
        public array $phpExtensions = [],
        public array $services = [],
        public array $requiredEnvVars = [],
        public array $defaultEnvVars = [],
        public array $runtimeRequirements = [],
        public array $extensionRequirements = [],
        public array $serviceRequirements = [],
        public array $environmentVariables = [],
        public array $actionItems = [],
        public array $warnings = [],
        public array $buildCommands = [],
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'framework' => $this->framework,
            'siteType' => $this->siteType,
            'projectType' => $this->projectType,
            'phpVersion' => $this->phpVersion,
            'nodeVersion' => $this->nodeVersion,
            'phpExtensions' => $this->phpExtensions,
            'services' => $this->services,
            'requiredEnvVars' => $this->requiredEnvVars,
            'defaultEnvVars' => $this->defaultEnvVars,
            'runtimeRequirements' => $this->runtimeRequirements,
            'extensionRequirements' => $this->extensionRequirements,
            'serviceRequirements' => $this->serviceRequirements,
            'environmentVariables' => $this->environmentVariables,
            'actionItems' => $this->actionItems,
            'warnings' => $this->warnings,
            'buildCommands' => $this->buildCommands,
        ];
    }
}
