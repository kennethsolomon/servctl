<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailAlias;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class ProvisionMailAlias
{
    public function execute(MailAlias $mailAlias): void
    {
        $mailDomain = $mailAlias->mailDomain;
        $server = $mailDomain->server;

        if (! $server) {
            return;
        }

        $ssh = $this->connect($server);

        try {
            $source = $mailAlias->source;
            $destination = $mailAlias->destination;
            $safeSource = escapeshellarg($source);

            $aliasEntry = "{$source} {$destination}";
            $ssh->exec("grep -q {$safeSource} /etc/postfix/virtual_aliases || echo ".escapeshellarg($aliasEntry).' >> /etc/postfix/virtual_aliases');
            $ssh->exec('postmap /etc/postfix/virtual_aliases');
        } finally {
            $ssh->disconnect();
        }
    }

    private function connect(Server $server): SSH2
    {
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            throw new RuntimeException('No SSH key found for server.');
        }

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
