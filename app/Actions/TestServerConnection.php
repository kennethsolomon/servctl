<?php

namespace App\Actions;

use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;

class TestServerConnection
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
        } catch (\Throwable $e) {
            return ['success' => false, 'message' => 'Connection failed: '.$e->getMessage()];
        }
    }
}
