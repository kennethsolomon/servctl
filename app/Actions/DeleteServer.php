<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Server;
use Illuminate\Support\Facades\Log;

final readonly class DeleteServer
{
    public function __construct(
        private DeleteSite $deleteSite,
        private RemoveMailDomain $removeMailDomain,
    ) {}

    public function execute(Server $server, bool $cleanupSsh = true): void
    {
        $server->load(['sites.linkedDatabase.databaseUsers', 'mailDomains', 'databases.databaseUsers']);

        foreach ($server->sites as $site) {
            $this->deleteSite->execute($site, deleteDatabase: true);
        }

        foreach ($server->mailDomains as $mailDomain) {
            if ($cleanupSsh) {
                try {
                    $this->removeMailDomain->execute($mailDomain);
                } catch (\Throwable $e) {
                    Log::warning('DeleteServer: mail domain SSH cleanup failed', [
                        'server_id' => $server->id,
                        'mail_domain_id' => $mailDomain->id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            $mailDomain->mailboxes()->delete();
            $mailDomain->mailAliases()->delete();
            $mailDomain->delete();
        }

        // Delete any databases not already cleaned up via site cascade
        foreach ($server->databases()->get() as $database) {
            $database->databaseUsers()->delete();
            $database->delete();
        }

        $server->delete();
    }
}
