<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailAlias;
use App\Services\SshService;
use RuntimeException;

final class ProvisionMailAlias
{
    public function __construct(
        private readonly SshService $sshService,
    ) {}

    public function execute(MailAlias $mailAlias): void
    {
        $mailDomain = $mailAlias->mailDomain;
        $server = $mailDomain->server;

        if (! $server) {
            return;
        }

        $ssh = $this->sshService->connectToServer($server);

        if (! $ssh) {
            throw new RuntimeException('SSH authentication failed.');
        }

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
}
