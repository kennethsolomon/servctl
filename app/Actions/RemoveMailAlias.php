<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\MailAlias;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final class RemoveMailAlias
{
    public function __construct(
        private readonly SshService $sshService,
    ) {}

    public function execute(MailAlias $mailAlias): void
    {
        $mailDomain = $mailAlias->mailDomain;
        $server = $mailDomain->server;

        if (! $server?->sshKey) {
            return;
        }

        try {
            $ssh = $this->sshService->connectToServer($server);

            if (! $ssh) {
                return;
            }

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
}
