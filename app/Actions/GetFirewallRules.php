<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class GetFirewallRules
{
    public function __construct(private SshService $sshService) {}

    /**
     * @return array{status: string, rules: list<array{number: int, to: string, action: string, from: string}>}|null
     */
    public function handle(Server $server): ?array
    {
        try {
            $ssh = $this->sshService->connectToServer($server, 15);

            if ($ssh === null) {
                return null;
            }

            $output = (string) $ssh->exec('sudo ufw status numbered 2>&1');
            $ssh->disconnect();

            return $this->parseOutput($output);
        } catch (Throwable $e) {
            Log::warning('GetFirewallRules: SSH failed', [
                'server_id' => $server->id,
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * @return array{status: string, rules: list<array{number: int, to: string, action: string, from: string}>}
     */
    private function parseOutput(string $output): array
    {
        $status = 'inactive';
        $rules = [];

        if (str_contains($output, 'Status: active')) {
            $status = 'active';
        } elseif (str_contains($output, 'Status: inactive')) {
            return ['status' => 'inactive', 'rules' => []];
        }

        $lines = explode("\n", $output);

        foreach ($lines as $line) {
            $line = trim($line);

            if (! preg_match('/^\[\s*(\d+)\]\s+(.+)$/', $line, $matches)) {
                continue;
            }

            $number = (int) $matches[1];
            $ruleBody = trim($matches[2]);

            $action = 'ALLOW';
            $from = 'Anywhere';
            $to = $ruleBody;

            if (preg_match('/^(.+?)\s+(ALLOW IN|DENY IN|ALLOW OUT|DENY OUT|ALLOW|DENY|REJECT IN|REJECT)\s+(.+)$/', $ruleBody, $parts)) {
                $to = trim($parts[1]);
                $action = trim($parts[2]);
                $from = trim($parts[3]);
            }

            $rules[] = [
                'number' => $number,
                'to' => $to,
                'action' => $action,
                'from' => $from,
            ];
        }

        return ['status' => $status, 'rules' => $rules];
    }
}
