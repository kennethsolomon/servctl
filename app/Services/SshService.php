<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

class SshService
{
    public function connectWithPassword(string $host, int $port, string $user, string $password, int $timeout = 15): ?SSH2
    {
        try {
            $ssh = new SSH2($host, $port);
            $ssh->setTimeout($timeout);

            if (! $ssh->login($user, $password)) {
                return null;
            }

            return $ssh;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Connect to a server using its stored SSH key.
     * Returns null if the connection fails for any reason.
     */
    public function connectToServer(Server $server, int $timeout = 30): ?SSH2
    {
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return null;
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout($timeout);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return null;
            }

            return $ssh;
        } catch (Throwable) {
            return null;
        }
    }
}
