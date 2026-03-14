<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailDomain;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class EnableSpamFiltering
{
    public function execute(MailDomain $mailDomain): void
    {
        $server = $mailDomain->server;

        if (! $server) {
            throw new RuntimeException('No server assigned to mail domain.');
        }

        $ssh = $this->connect($server);

        try {
            // Install rspamd if not present
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get update -y 2>&1');
            $ssh->exec('DEBIAN_FRONTEND=noninteractive apt-get install -y rspamd 2>&1');

            // Configure rspamd worker proxy
            $workerConf = 'bind_socket = "localhost:11332";';
            $ssh->exec('mkdir -p /etc/rspamd/local.d');
            $ssh->exec('echo '.escapeshellarg($workerConf).' | tee /etc/rspamd/local.d/worker-proxy.inc');

            // Add rspamd milter to Postfix (prepend before opendkim)
            $ssh->exec("postconf -e 'smtpd_milters = inet:localhost:11332, inet:localhost:8891'");
            $ssh->exec("postconf -e 'non_smtpd_milters = inet:localhost:11332, inet:localhost:8891'");

            // Enable and start rspamd
            $ssh->exec('systemctl enable rspamd 2>&1');
            $ssh->exec('systemctl restart rspamd 2>&1');
            $ssh->exec('systemctl reload postfix 2>&1');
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
        $ssh->setTimeout(120);

        if (! $ssh->login($server->ssh_user, $privateKey)) {
            throw new RuntimeException('SSH authentication failed.');
        }

        return $ssh;
    }
}
