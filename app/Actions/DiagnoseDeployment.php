<?php

declare(strict_types=1);

namespace App\Actions;

use App\DTOs\DiagnosticResult;

final class DiagnoseDeployment
{
    /**
     * @return DiagnosticResult[]
     */
    public function execute(string $errorOutput): array
    {
        $results = [];

        foreach ($this->patterns() as $pattern) {
            if (preg_match($pattern['regex'], $errorOutput)) {
                $results[] = new DiagnosticResult(
                    severity: $pattern['severity'],
                    title: $pattern['title'],
                    description: $pattern['description'],
                    suggestion: $pattern['suggestion'],
                    steps: $pattern['steps'],
                    docsUrl: $pattern['docsUrl'] ?? null,
                );
            }
        }

        if ($results === []) {
            $results[] = $this->fallback($errorOutput);
        }

        return $results;
    }

    /**
     * @return array<int, array{regex: string, severity: string, title: string, description: string, suggestion: string, steps: string[], docsUrl?: string}>
     */
    private function patterns(): array
    {
        return [
            [
                'regex' => '/Your requirements could not be resolved|composer.*failed|composer install.*error/i',
                'severity' => 'error',
                'title' => 'Composer Install Failed',
                'description' => 'Composer could not resolve your package dependencies.',
                'suggestion' => 'Check your composer.json for version conflicts or syntax errors.',
                'steps' => [
                    'Run `composer validate` locally to check syntax',
                    'Run `composer install` locally to reproduce the error',
                    'Check for conflicting package version requirements',
                ],
                'docsUrl' => 'https://getcomposer.org/doc/articles/troubleshooting.md',
            ],
            [
                'regex' => '/npm ci can only install|package-lock\.json.*out of sync|Missing:.*from lock file/i',
                'severity' => 'error',
                'title' => 'npm Lock File Out of Sync',
                'description' => 'Your package.json and package-lock.json are out of sync.',
                'suggestion' => 'Run `npm install` locally to regenerate the lock file, then commit it.',
                'steps' => [
                    'Run `npm install` locally',
                    'Commit the updated `package-lock.json`',
                    'Push and redeploy',
                ],
            ],
            [
                'regex' => '/npm run build.*failed|Build failed with exit code|ERROR.*Build failed/i',
                'severity' => 'error',
                'title' => 'Build Failed',
                'description' => 'The npm build script failed during compilation.',
                'suggestion' => 'Check for TypeScript errors or missing imports in your source code.',
                'steps' => [
                    'Run `npm run build` locally to reproduce the error',
                    'Fix any TypeScript or import errors shown',
                    'Ensure all environment variables required at build time are set',
                ],
            ],
            [
                'regex' => '/php artisan migrate.*failed|SQLSTATE|SQL syntax/i',
                'severity' => 'error',
                'title' => 'Database Migration Failed',
                'description' => 'A database migration failed to apply.',
                'suggestion' => 'Check your migration files for SQL conflicts or schema issues.',
                'steps' => [
                    'Run `php artisan migrate:status` to see pending migrations',
                    'Check the migration file for syntax errors',
                    'Ensure the database user has ALTER TABLE privileges',
                ],
            ],
            [
                'regex' => '/Permission denied/i',
                'severity' => 'error',
                'title' => 'Permission Denied',
                'description' => 'The deploy process could not write to a file or directory.',
                'suggestion' => 'Run `chown -R www-data:www-data /var/www/your-site` on the server to fix ownership.',
                'steps' => [
                    'SSH into the server',
                    'Run: `sudo chown -R www-data:www-data /var/www/{domain}`',
                    'Run: `sudo chmod -R 775 /var/www/{domain}/storage`',
                ],
            ],
            [
                'regex' => '/No space left on device/i',
                'severity' => 'error',
                'title' => 'Disk Full',
                'description' => 'The server disk has no space left.',
                'suggestion' => 'Free up disk space on the server before redeploying.',
                'steps' => [
                    'SSH into the server',
                    'Run: `df -h` to check disk usage',
                    'Delete old releases: `ls /var/www/{domain}/releases`',
                    'Clear logs: `truncate -s 0 /var/www/{domain}/storage/logs/*.log`',
                ],
            ],
            [
                'regex' => '/EADDRINUSE|address already in use/i',
                'severity' => 'error',
                'title' => 'Port Already in Use',
                'description' => 'Another process is already using the port your app needs.',
                'suggestion' => 'Find and stop the conflicting process or configure your app to use a different port.',
                'steps' => [
                    'Run: `sudo lsof -i :<port>` to identify the conflicting process',
                    'Stop it with: `sudo kill -9 <pid>`',
                    'Or configure your app to use a different port',
                ],
            ],
            [
                'regex' => '/Allowed memory size.*exhausted|PHP Fatal error.*memory/i',
                'severity' => 'error',
                'title' => 'PHP Memory Limit Exceeded',
                'description' => 'PHP ran out of memory during the deployment process.',
                'suggestion' => 'Increase the PHP memory limit in php.ini or run the command with -d memory_limit=-1.',
                'steps' => [
                    'Run: `php -d memory_limit=-1 /usr/bin/composer install`',
                    'Or increase `memory_limit` in `/etc/php/{version}/cli/php.ini`',
                    'Restart PHP-FPM after changing php.ini',
                ],
            ],
        ];
    }

    private function fallback(string $errorOutput): DiagnosticResult
    {
        $preview = mb_substr($errorOutput, 0, 200);

        return new DiagnosticResult(
            severity: 'error',
            title: 'Deployment Error',
            description: 'An unexpected error occurred during deployment.',
            suggestion: 'Check the full deployment log for details.',
            steps: [
                'Review the complete deployment log above',
                'SSH into the server and check system logs: `sudo journalctl -xe`',
                "Error preview: {$preview}",
            ],
        );
    }
}
