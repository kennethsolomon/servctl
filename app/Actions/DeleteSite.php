<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class DeleteSite
{
    public function __construct(private SshService $sshService) {}

    public function execute(Site $site, bool $deleteDatabase = false): void
    {
        if ($site->status !== 'active') {
            $site->delete();

            return;
        }

        $server = $site->server;

        try {
            $ssh = $this->sshService->connectToServer($server);

            if ($ssh !== null) {
                $safeDomain = escapeshellarg($site->domain);
                $deployPath = config('servctl.deploy_path', '/home/deploy');

                // Stop workers
                $ssh->exec("pm2 delete {$safeDomain}-worker 2>/dev/null || true");
                $ssh->exec("pkill -f \"queue:work.*{$site->domain}\" 2>/dev/null || true");

                // Remove supervisor configs
                $ssh->exec("rm -f /etc/supervisor/conf.d/worker-{$site->domain}.conf /etc/supervisor/conf.d/reverb-{$site->domain}.conf 2>/dev/null || true");
                $ssh->exec('supervisorctl reread && supervisorctl update 2>/dev/null || true');

                // Remove nginx config
                $ssh->exec("sudo rm -f /etc/nginx/sites-enabled/{$site->domain} /etc/nginx/sites-available/{$site->domain}");
                $ssh->exec('sudo nginx -t 2>/dev/null && sudo systemctl reload nginx');

                // Remove site files
                $ssh->exec("sudo rm -rf {$deployPath}/{$site->domain}");

                $ssh->disconnect();
            }
        } catch (Throwable $e) {
            Log::warning('DeleteSite: SSH cleanup failed', [
                'site_id' => $site->id,
                'domain' => $site->domain,
                'error' => $e->getMessage(),
            ]);
        }

        if ($deleteDatabase) {
            /** @var Database|null $database */
            $database = $site->linkedDatabase()->with('databaseUsers')->first();

            if ($database !== null) {
                try {
                    $ssh2 = $this->sshService->connectToServer($server);

                    if ($ssh2 !== null) {
                        foreach ($database->databaseUsers as $dbUser) {
                            $safeUsername = escapeshellarg($dbUser->username);

                            if ($database->type === 'mysql') {
                                $ssh2->exec("mysql -e \"DROP USER IF EXISTS {$safeUsername}@'%'; FLUSH PRIVILEGES;\"");
                            } else {
                                $ssh2->exec("sudo -u postgres psql -c \"DROP ROLE IF EXISTS {$safeUsername};\"");
                            }
                        }

                        $safeDbName = escapeshellarg($database->name);

                        if ($database->type === 'mysql') {
                            $ssh2->exec("mysql -e \"DROP DATABASE IF EXISTS \`{$database->name}\`\"");
                        } else {
                            $ssh2->exec("sudo -u postgres psql -c \"DROP DATABASE IF EXISTS {$safeDbName};\"");
                        }

                        $ssh2->disconnect();
                    }
                } catch (Throwable $e) {
                    Log::warning('DeleteSite: database SSH drop failed', [
                        'site_id' => $site->id,
                        'database_id' => $database->id,
                        'error' => $e->getMessage(),
                    ]);
                }

                $database->databaseUsers()->delete();
                $database->delete();
            }
        }

        $site->delete();
    }
}
