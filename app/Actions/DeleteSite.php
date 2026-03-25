<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\Database;
use App\Models\DatabaseUser;
use App\Models\Server;
use App\Models\Site;
use App\Services\SshService;
use Illuminate\Support\Facades\Log;
use Throwable;

final readonly class DeleteSite
{
    public function __construct(private SshService $sshService) {}

    public function execute(Site $site, bool $deleteDatabase = false): void
    {
        /** @var Server|null $server */
        $server = $site->server;

        if ($site->status === 'active') {
            if (! $server instanceof Server) {
                Log::warning('DeleteSite: server not found', [
                    'site_id' => $site->id,
                    'domain' => $site->domain,
                ]);
            } else {
                try {
                    $ssh = $this->sshService->connectToServer($server);

                    if ($ssh !== null) {
                        $safeDomain = escapeshellarg($site->domain);
                        $deployPath = config('servctl.deploy_path', '/home/deploy');
                        $deployPathStr = is_string($deployPath) ? $deployPath : '/home/deploy';
                        $safeDeployPath = escapeshellarg($deployPathStr);

                        // Stop workers
                        $ssh->exec("pm2 delete {$safeDomain}-worker 2>/dev/null || true");
                        $ssh->exec("domain={$safeDomain}; pkill -f \"queue:work.*\${domain}\" 2>/dev/null || true");

                        // Remove supervisor configs
                        $ssh->exec("rm -f /etc/supervisor/conf.d/worker-{$safeDomain}.conf /etc/supervisor/conf.d/reverb-{$safeDomain}.conf 2>/dev/null || true");
                        $ssh->exec('supervisorctl reread && supervisorctl update 2>/dev/null || true');

                        // Remove scheduler cron entry
                        $safeGrepPattern = escapeshellarg("{$site->domain}.*schedule:run");
                        $ssh->exec("crontab -l 2>/dev/null | grep -v {$safeGrepPattern} | crontab - 2>/dev/null || true");

                        // Remove nginx config
                        $ssh->exec("sudo rm -f /etc/nginx/sites-enabled/{$safeDomain} /etc/nginx/sites-available/{$safeDomain}");
                        $ssh->exec('sudo nginx -t 2>/dev/null && sudo systemctl reload nginx');

                        // Remove site files
                        $ssh->exec("sudo rm -rf {$safeDeployPath}/{$safeDomain}");

                        $ssh->disconnect();
                    }
                } catch (Throwable $e) {
                    Log::warning('DeleteSite: SSH cleanup failed', [
                        'site_id' => $site->id,
                        'domain' => $site->domain,
                        'error' => $e::class,
                    ]);
                }
            }
        }

        if ($deleteDatabase) {
            /** @var Database|null $database */
            $database = $site->linkedDatabase()->where('user_id', $site->user_id)->with('databaseUsers')->first();

            if ($database !== null) {
                if ($server instanceof Server) {
                    try {
                        $ssh2 = $this->sshService->connectToServer($server);

                        if ($ssh2 !== null) {
                            /** @var DatabaseUser $dbUser */
                            foreach ($database->databaseUsers as $dbUser) {
                                if ($database->type === 'mysql') {
                                    $mysqlSafeUsername = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $dbUser->username);
                                    $ssh2->exec("mysql -e \"DROP USER IF EXISTS '{$mysqlSafeUsername}'@'%'; FLUSH PRIVILEGES;\"");
                                } else {
                                    $safeUsername = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $dbUser->username);
                                    $ssh2->exec("sudo -u postgres psql -c \"DROP ROLE IF EXISTS {$safeUsername};\"");
                                }
                            }

                            if ($database->type === 'mysql') {
                                $mysqlSafeDbName = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
                                $ssh2->exec("mysql -e \"DROP DATABASE IF EXISTS \`{$mysqlSafeDbName}\`\"");
                            } else {
                                $safeDbName = (string) preg_replace('/[^a-zA-Z0-9_]/', '', (string) $database->name);
                                $ssh2->exec("sudo -u postgres psql -c \"DROP DATABASE IF EXISTS {$safeDbName};\"");
                            }

                            $ssh2->disconnect();
                        }
                    } catch (Throwable $e) {
                        Log::warning('DeleteSite: database SSH drop failed', [
                            'site_id' => $site->id,
                            'database_id' => $database->id,
                            'error' => $e::class,
                        ]);
                    }
                }

                $database->databaseUsers()->delete();
                $database->delete();
            }
        }

        $site->delete();
    }
}
