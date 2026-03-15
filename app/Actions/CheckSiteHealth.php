<?php

declare(strict_types=1);

namespace App\Actions;

use App\DTOs\DiagnosticResult;
use App\Models\Site;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

final class CheckSiteHealth
{
    public function execute(Site $site): ?DiagnosticResult
    {
        // SSRF prevention — skip health check for private/loopback/link-local IPs
        if ($this->isPrivateHost($site->url)) {
            return null;
        }

        try {
            $response = Http::timeout(10)->get($site->url);

            $status = $response->status();
            $body = $response->body();

            if ($status >= 200 && $status < 300) {
                if (trim($body) === '') {
                    return new DiagnosticResult(
                        severity: 'warning',
                        title: 'Blank Page',
                        description: 'The site responded with an empty body.',
                        suggestion: 'Check your web root and index file configuration.',
                        steps: [
                            'Verify the web root points to the correct directory',
                            'Ensure your index.php or index.html exists',
                            'Check Nginx error logs: `sudo tail -f /var/log/nginx/error.log`',
                        ],
                    );
                }

                return null;
            }

            return $this->diagnosticForStatus($status);
        } catch (ConnectionException) {
            return new DiagnosticResult(
                severity: 'error',
                title: 'Connection Timeout',
                description: 'Could not connect to the site — DNS may not be resolving yet.',
                suggestion: 'Wait for DNS propagation or check your domain\'s A record.',
                steps: [
                    'Check DNS: `dig {$site->domain}`',
                    'Verify the A record points to your server IP',
                    'DNS propagation can take up to 24-48 hours',
                ],
            );
        }
    }

    private function isPrivateHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return true;
        }

        if (! filter_var($host, FILTER_VALIDATE_IP)) {
            return false; // domain name — allow
        }

        // Block private (RFC 1918), loopback, and link-local (169.254.x / AWS metadata)
        return ! filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    }

    private function diagnosticForStatus(int $status): DiagnosticResult
    {
        return match (true) {
            $status === 502 => new DiagnosticResult(
                severity: 'error',
                title: 'App Not Running (502)',
                description: 'Nginx received a bad gateway response — the application process is not running.',
                suggestion: 'Start the application process (PHP-FPM, Node, etc.) and check for startup errors.',
                steps: [
                    'Check PHP-FPM: `sudo systemctl status php{version}-fpm`',
                    'Check Nginx: `sudo systemctl status nginx`',
                    'Check error log: `sudo tail -f /var/log/nginx/error.log`',
                ],
            ),
            $status === 500 => new DiagnosticResult(
                severity: 'error',
                title: 'App Crashed (500)',
                description: 'The application returned a 500 Internal Server Error.',
                suggestion: 'Check your application logs for exceptions.',
                steps: [
                    'Check Laravel log: `tail -f storage/logs/laravel.log`',
                    'Enable debug mode temporarily: `APP_DEBUG=true` in .env',
                    'Check PHP error log: `sudo tail -f /var/log/php{version}-fpm.log`',
                ],
            ),
            $status === 404 => new DiagnosticResult(
                severity: 'warning',
                title: 'Page Not Found (404)',
                description: 'The site returned a 404 — the web root or index file may be misconfigured.',
                suggestion: 'Check your Nginx web root configuration.',
                steps: [
                    'Verify web root in Nginx config: `sudo cat /etc/nginx/sites-enabled/{domain}`',
                    'Ensure your application files are in the expected directory',
                    'Check that index.php or index.html exists in the web root',
                ],
            ),
            default => new DiagnosticResult(
                severity: 'warning',
                title: "HTTP {$status} Response",
                description: "The site returned an HTTP {$status} status code.",
                suggestion: 'Check your application and server logs for more details.',
                steps: [
                    'Review the deployment log above',
                    'Check Nginx error log: `sudo tail -f /var/log/nginx/error.log`',
                ],
            ),
        };
    }
}
