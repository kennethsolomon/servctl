<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Services\SshService;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class GetSslCertificates
{
    public function __construct(private SshService $sshService) {}

    /**
     * @return list<array{domain: string, expiry: string, days_remaining: int, status: string}>|null
     */
    public function handle(Server $server): ?array
    {
        try {
            $ssh = $this->sshService->connectToServer($server, 15);

            if ($ssh === null) {
                return null;
            }

            $output = (string) $ssh->exec('sudo certbot certificates 2>&1');
            $ssh->disconnect();

            return $this->parseOutput($output);
        } catch (Throwable $e) {
            Log::warning('GetSslCertificates: SSH failed', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return list<array{domain: string, expiry: string, days_remaining: int, status: string}>
     */
    private function parseOutput(string $output): array
    {
        $certs = [];
        $blocks = preg_split('/Certificate Name:/', $output);

        if ($blocks === false) {
            return [];
        }

        // Skip the first block (preamble before first cert)
        array_shift($blocks);

        foreach ($blocks as $block) {
            $domain = '';
            $expiry = '';
            $daysRemaining = 0;

            if (preg_match('/Domains:\s*(.+)/m', $block, $m)) {
                $domain = trim($m[1]);
            }

            if (preg_match('/Expiry Date:\s*(\d{4}-\d{2}-\d{2})/m', $block, $m)) {
                $expiry = $m[1];

                try {
                    $daysRemaining = (int) Carbon::now()->startOfDay()->diffInDays(Carbon::parse($expiry)->startOfDay(), false);
                } catch (Throwable) {
                    $daysRemaining = 0;
                }
            }

            if ($domain === '' && $expiry === '') {
                continue;
            }

            $status = 'active';
            if ($daysRemaining < 0) {
                $status = 'expired';
            } elseif ($daysRemaining <= 7) {
                $status = 'critical';
            } elseif ($daysRemaining <= 14) {
                $status = 'warning';
            }

            $certs[] = [
                'domain' => $domain,
                'expiry' => $expiry,
                'days_remaining' => $daysRemaining,
                'status' => $status,
            ];
        }

        return $certs;
    }
}
