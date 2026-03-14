<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Mailbox;
use App\Models\Server;
use Illuminate\Support\Facades\Crypt;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use RuntimeException;

final class ProvisionMailbox
{
    public function execute(Mailbox $mailbox): void
    {
        $mailDomain = $mailbox->mailDomain;
        $server = $mailDomain->server;

        if (! $server) {
            $mailbox->update(['status' => 'failed']);

            return;
        }

        $ssh = $this->connect($server);

        try {
            $email = $mailbox->email;
            $domain = $mailDomain->domain;
            [$user] = explode('@', $email);
            $safeEmail = escapeshellarg($email);
            $safeDomain = escapeshellarg($domain);
            $safeUser = escapeshellarg($user);

            // Generate bcrypt password hash locally (avoids exposing password in server process list)
            $password = decrypt($mailbox->password_encrypted);
            $bcryptHash = password_hash($password, PASSWORD_BCRYPT);
            $hash = '{BLF-CRYPT}'.$bcryptHash;
            unset($password);

            // Add to Dovecot users file: email:{hash}::5000:mail::/var/mail/vhosts/domain/user::userdb_quota_rule=*:storage=QUOTAM
            $quotaMb = $mailbox->quota_mb;
            $userLine = "{$email}:{$hash}::5000:mail::/var/mail/vhosts/{$domain}/{$user}::userdb_quota_rule=*:storage={$quotaMb}M";
            $ssh->exec("grep -q {$safeEmail} /etc/dovecot/users || echo ".escapeshellarg($userLine).' >> /etc/dovecot/users');

            // Add to Postfix virtual mailbox map
            $mailboxEntry = "{$email} {$domain}/{$user}/Maildir/";
            $ssh->exec("grep -q {$safeEmail} /etc/postfix/virtual_mailboxes || echo ".escapeshellarg($mailboxEntry).' >> /etc/postfix/virtual_mailboxes');
            $ssh->exec('postmap /etc/postfix/virtual_mailboxes');

            // Create maildir
            $ssh->exec("mkdir -p /var/mail/vhosts/{$safeDomain}/{$safeUser}/Maildir/{new,cur,tmp}");
            $ssh->exec("chown -R vmail:mail /var/mail/vhosts/{$safeDomain}/{$safeUser}");

            // Clear reversible password now that bcrypt hash is on the server
            $mailbox->forceFill(['password_encrypted' => null, 'status' => 'active'])->save();
        } catch (\Throwable $e) {
            $mailbox->update(['status' => 'failed']);

            throw $e;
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
