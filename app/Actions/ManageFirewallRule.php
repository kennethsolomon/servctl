<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class ManageFirewallRule
{
    public function __construct(private SshService $sshService) {}

    /**
     * @return array{success: bool, output: string}
     */
    public function addRule(Server $server, int $port, string $protocol, string $action, ?string $sourceIp = null): array
    {
        $safeAction = $action === 'deny' ? 'deny' : 'allow';
        $safeProtocol = $protocol === 'udp' ? 'udp' : 'tcp';

        if ($sourceIp !== null && $sourceIp !== '') {
            $safeSrc = escapeshellarg($sourceIp);
            $safePort = escapeshellarg((string) $port);

            if ($protocol === 'both') {
                $command = "sudo ufw {$safeAction} from {$safeSrc} to any port {$safePort}";
            } else {
                $command = "sudo ufw {$safeAction} from {$safeSrc} to any port {$safePort} proto {$safeProtocol}";
            }
        } else {
            if ($protocol === 'both') {
                $command = "sudo ufw {$safeAction} {$port}";
            } else {
                $command = "sudo ufw {$safeAction} {$port}/{$safeProtocol}";
            }
        }

        return $this->execute($server, $command);
    }

    /**
     * @return array{success: bool, output: string}
     */
    public function deleteRule(Server $server, int $number): array
    {
        $safeNumber = escapeshellarg((string) $number);

        return $this->execute($server, "sudo ufw --force delete {$safeNumber}");
    }

    /**
     * @return array{success: bool, output: string}
     */
    public function toggle(Server $server, bool $enable): array
    {
        $command = $enable
            ? 'echo "y" | sudo ufw enable'
            : 'sudo ufw disable';

        return $this->execute($server, $command);
    }

    /**
     * @return array{success: bool, output: string}
     */
    private function execute(Server $server, string $command): array
    {
        try {
            $ssh = $this->sshService->connectToServer($server, 15);

            if ($ssh === null) {
                return ['success' => false, 'output' => 'SSH connection failed.'];
            }

            $output = (string) $ssh->exec($command . ' 2>&1');
            $exitCode = $ssh->getExitStatus();
            $ssh->disconnect();

            return [
                'success' => $exitCode === 0,
                'output' => $output,
            ];
        } catch (Throwable $e) {
            Log::warning('ManageFirewallRule: SSH failed', [
                'server_id' => $server->id,
                'command' => $command,
                'error' => $e->getMessage(),
            ]);

            return ['success' => false, 'output' => 'SSH connection failed.'];
        }
    }
}
