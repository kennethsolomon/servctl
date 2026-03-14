<?php

declare(strict_types=1);

namespace App\Actions;

use phpseclib3\Net\SSH2;

final class DetectProjectRuntime
{
    /**
     * @return array{php_version: string|null, node_version: string|null}
     */
    public function detect(SSH2 $ssh, string $releaseDir): array
    {
        return [
            'php_version' => $this->detectPhpVersion($ssh, $releaseDir),
            'node_version' => $this->detectNodeVersion($ssh, $releaseDir),
        ];
    }

    private function detectPhpVersion(SSH2 $ssh, string $releaseDir): ?string
    {
        $composerJson = trim($ssh->exec("cat {$releaseDir}/composer.json 2>/dev/null"));

        if ($composerJson === '') {
            return null;
        }

        $data = json_decode($composerJson, true);

        if (! is_array($data)) {
            return null;
        }

        $constraint = $data['require']['php'] ?? null;

        if (! is_string($constraint)) {
            return null;
        }

        return $this->resolvePhpVersion($constraint);
    }

    private function detectNodeVersion(SSH2 $ssh, string $releaseDir): ?string
    {
        // Check .nvmrc first
        $nvmrc = trim($ssh->exec("cat {$releaseDir}/.nvmrc 2>/dev/null"));

        if ($nvmrc !== '') {
            return $this->normalizeNodeVersion($nvmrc);
        }

        // Check .node-version
        $nodeVersion = trim($ssh->exec("cat {$releaseDir}/.node-version 2>/dev/null"));

        if ($nodeVersion !== '') {
            return $this->normalizeNodeVersion($nodeVersion);
        }

        // Check package.json engines.node
        $packageJson = trim($ssh->exec("cat {$releaseDir}/package.json 2>/dev/null"));

        if ($packageJson === '') {
            return null;
        }

        $data = json_decode($packageJson, true);

        if (! is_array($data)) {
            return null;
        }

        $constraint = $data['engines']['node'] ?? null;

        if (! is_string($constraint)) {
            return null;
        }

        return $this->resolveNodeVersion($constraint);
    }

    /**
     * Parse PHP version constraint like "^8.2", ">=8.1", "~8.3.0", "8.4.*"
     * and return the major.minor version (e.g., "8.2").
     */
    private function resolvePhpVersion(string $constraint): ?string
    {
        // Remove spaces and OR operators — take the first constraint
        $constraint = trim(explode('||', $constraint)[0]);
        $constraint = trim(explode('|', $constraint)[0]);

        // Extract version number from constraint
        if (preg_match('/(\d+\.\d+)/', $constraint, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Parse Node version constraint and return major version (e.g., "22").
     */
    private function resolveNodeVersion(string $constraint): ?string
    {
        if (preg_match('/(\d+)/', $constraint, $matches)) {
            return $matches[1];
        }

        return null;
    }

    private function normalizeNodeVersion(string $version): ?string
    {
        $version = ltrim(trim($version), 'v');

        if (preg_match('/^(\d+)/', $version, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
