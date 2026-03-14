<?php

declare(strict_types=1);

namespace App\Actions;

use Throwable;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

final class TestServerConnection
{
    /**
     * @return array{success: bool, message: string}
     */
    public function handle(Server $server): array
    {
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return ['success' => false, 'message' => 'No SSH key found for this server.'];
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(10);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return ['success' => false, 'message' => 'SSH authentication failed.'];
            }

            $ssh->disconnect();

            return ['success' => true, 'message' => 'Connection successful.'];
        } catch (Throwable $e) {
            Log::error('SSH connection failed', ['server_id' => $server->id, 'error' => $e->getMessage()]);

            return ['success' => false, 'message' => 'Connection failed. Check your server IP, port, and SSH key configuration.'];
        }
    }
}
