<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailAlias;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;
use Throwable;

final class RemoveMailAlias
{
    public function execute(MailAlias $mailAlias): void
    {
        $mailDomain = $mailAlias->mailDomain;
        $server = $mailDomain->server;

        if (! $server?->sshKey) {
            return;
        }

        try {
            $ssh = $this->connect($server);

            $sedSafe = str_replace(['.', '@'], ['\.', '\@'], $mailAlias->source);

            $ssh->exec('sed -i '.escapeshellarg("/^{$sedSafe} /d").' /etc/postfix/virtual_aliases 2>/dev/null');
            $ssh->exec('postmap /etc/postfix/virtual_aliases 2>/dev/null');

            $ssh->disconnect();
        } catch (Throwable $e) {
            Log::warning('Failed to remove mail alias from server', [
                'alias_id' => $mailAlias->id,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function connect(Server $server): SSH2
    {
        $sshKey = $server->sshKey;
        $privateKey = PublicKeyLoader::load(
            Crypt::decryptString($sshKey->private_key_encrypted)
        );

        $ssh = new SSH2($server->ip, $server->ssh_port);
        $ssh->setTimeout(30);

        if (! $ssh->login($server->ssh_user, $privateKey)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        return $ssh;
    }
}
