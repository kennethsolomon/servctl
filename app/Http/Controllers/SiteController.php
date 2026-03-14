<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LinkDatabaseToSite;
use App\Actions\LogActivity;
use App\Actions\ManageScheduler;
use App\Actions\ManageWorker;
use App\Actions\SetupDefaultEnvVars;
use App\Http\Requests\StoreSiteRequest;
use App\Jobs\CreateDatabaseJob;
use App\Jobs\DeploySite;
use App\Jobs\LinkDatabaseToSiteJob;
use App\Jobs\ProvisionSiteJob;
use App\Jobs\RequestSslCertificate;
use App\Models\Database;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Rules\ValidDomain;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;
use phpseclib3\Crypt\PublicKeyLoader;
use phpseclib3\Net\SSH2;
use Throwable;

final class SiteController extends Controller
{
    public function create(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('projects/sites/create', [
            'project' => $project,
            'servers' => $request->user()->servers()->latest()->get(),
            'sourceProviders' => $request->user()->sourceProviders()->latest()->get(),
        ]);
    }

    public function store(StoreSiteRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);

        $validated = $request->validated();
        $validated['project_id'] = $project->id;

        if (empty($validated['domain'])) {
            $server = Server::findOrFail($validated['server_id']);
            $validated['domain'] = $server->ip;
        }

        $site = $request->user()->sites()->create($validated);

        LogActivity::log('site.created', $site, ['domain' => $site->domain, 'type' => $site->type]);

        (new SetupDefaultEnvVars)->execute($site);

        ProvisionSiteJob::dispatch($site);

        // Optional: create and link a database
        if (! empty($validated['create_database'])) {
            /** @var Database $database */
            $database = $request->user()->databases()->create([
                'server_id' => $validated['server_id'],
                'project_id' => $project->id,
                'name' => $validated['database_name'],
                'type' => $validated['database_type'],
                'status' => 'pending',
            ]);

            Bus::chain([
                new CreateDatabaseJob($database),
                new LinkDatabaseToSiteJob($database, $site),
            ])->dispatch();
        }

        if ($site->repository) {
            $deployment = $site->deployments()->create([
                'branch' => $site->branch ?? 'main',
                'status' => 'pending',
            ]);

            DeploySite::dispatch($deployment);

            return to_route('projects.deployments.show', [$project, $site, $deployment])
                ->with('flash', ['message' => 'Site created and first deployment started!']);
        }

        return to_route('projects.sites.show', [$project, $site])
            ->with('flash', ['message' => 'Site created. Add a repository and deploy when ready.']);
    }

    public function show(Project $project, Site $site): Response
    {
        $this->authorize('view', $site);

        $site->load(['server', 'deployments' => fn ($q) => $q->latest()->limit(10), 'linkedDatabase.server', 'linkedDatabase.databaseUsers']);

        $connectionInfo = null;
        $linkedDb = $site->linkedDatabase;

        if ($linkedDb) {
            $firstUser = $linkedDb->databaseUsers->first();

            if ($firstUser && $linkedDb->server) {
                $host = $linkedDb->server->ip;
                $port = $linkedDb->type === 'mysql' ? '3306' : '5432';
                $password = Crypt::decryptString($firstUser->password_encrypted);
                $driver = $linkedDb->type === 'mysql' ? 'mysql' : 'postgresql';

                $connectionInfo = [
                    'host' => $host,
                    'port' => $port,
                    'database' => $linkedDb->name,
                    'username' => $firstUser->username,
                    'password' => $password,
                    'connection_string' => "{$driver}://{$firstUser->username}:{$password}@{$host}:{$port}/{$linkedDb->name}",
                ];
            }
        }

        return Inertia::render('projects/sites/show', [
            'project' => $project,
            'site' => $site,
            'linkedDatabase' => $linkedDb,
            'connectionInfo' => $connectionInfo,
        ]);
    }

    public function destroy(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        $site->delete();

        return to_route('projects.show', $project);
    }

    public function startWorker(Project $project, Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageWorker->start($site);

        return back()->with('flash', ['message' => 'Queue worker started.']);
    }

    public function stopWorker(Project $project, Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageWorker->stop($site);

        return back()->with('flash', ['message' => 'Queue worker stopped.']);
    }

    public function enableScheduler(Project $project, Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageScheduler->enable($site);

        return back()->with('flash', ['message' => 'Scheduler enabled.']);
    }

    public function disableScheduler(Project $project, Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageScheduler->disable($site);

        return back()->with('flash', ['message' => 'Scheduler disabled.']);
    }

    public function checkDns(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->hasCustomDomain()) {
            $site->update(['dns_verified' => true]);

            return back()->with('flash', ['message' => 'IP-based site — DNS verification not required.']);
        }

        $records = dns_get_record($site->domain, DNS_A);
        $serverIp = $site->server->ip;
        $verified = false;

        if ($records) {
            foreach ($records as $record) {
                if (isset($record['ip']) && $record['ip'] === $serverIp) {
                    $verified = true;
                    break;
                }
            }
        }

        $site->update(['dns_verified' => $verified]);

        if ($verified) {
            return back()->with('flash', ['message' => 'DNS verified. Your domain points to the correct server.']);
        }

        return back()->with('flash', ['message' => "DNS not yet configured. Point your domain's A record to {$serverIp}."]);
    }

    public function requestSsl(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if (! $site->dns_verified) {
            return back()->with('flash', ['message' => 'DNS must be verified before requesting SSL.']);
        }

        if (! $site->hasCustomDomain()) {
            return back()->with('flash', ['message' => 'SSL is not available for IP-based sites.']);
        }

        $site->update(['ssl_status' => 'pending']);

        RequestSslCertificate::dispatch($site);

        return back()->with('flash', ['message' => 'SSL certificate request started.']);
    }

    public function provision(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        ProvisionSiteJob::dispatch($site);

        return back()->with('flash', ['message' => 'Site provisioning started.']);
    }

    public function settings(Project $project, Site $site): Response
    {
        $this->authorize('update', $site);

        return Inertia::render('projects/sites/settings', [
            'project' => $project,
            'site' => $site->load('server'),
        ]);
    }

    public function updateSettings(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'domain' => ['nullable', 'string', 'max:255', new ValidDomain],
            'type' => ['required', 'string', 'in:laravel,laravel-echo,nextjs,nuxtjs,nodejs,static'],
            'php_version' => ['nullable', 'string', 'max:10'],
            'web_root' => ['nullable', 'string', 'max:255'],
            'branch' => ['nullable', 'string', 'max:255'],
        ]);

        if (empty($validated['domain'])) {
            $validated['domain'] = $site->server->ip;
        }

        if ($validated['domain'] !== $site->domain) {
            $validated['dns_verified'] = false;
            $validated['ssl_status'] = 'none';
        }

        $site->update($validated);

        return back()->with('flash', ['message' => 'Site settings updated.']);
    }

    public function logs(Project $project, Site $site): Response
    {
        $this->authorize('view', $site);

        return Inertia::render('projects/sites/logs', [
            'project' => $project,
            'site' => $site->load('server'),
        ]);
    }

    public function tailLog(Request $request, Project $project, Site $site): JsonResponse
    {
        $this->authorize('view', $site);

        $validated = $request->validate([
            'file' => ['required', 'string', 'in:laravel,nginx-access,nginx-error,supervisor-reverb,supervisor-worker'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:500'],
        ]);

        $server = $site->server;
        $sshKey = $server->sshKey;

        if (! $sshKey) {
            return response()->json(['output' => 'No SSH key for this server.', 'lines' => []]);
        }

        try {
            $privateKey = PublicKeyLoader::load(
                Crypt::decryptString($sshKey->private_key_encrypted)
            );

            $ssh = new SSH2($server->ip, $server->ssh_port);
            $ssh->setTimeout(10);

            if (! $ssh->login($server->ssh_user, $privateKey)) {
                return response()->json(['output' => 'SSH authentication failed.', 'lines' => []]);
            }

            $domain = $site->domain;
            $n = $validated['lines'] ?? 100;
            $basePath = config('servctl.deploy_path', '/home/deploy');

            $logPath = match ($validated['file']) {
                'laravel' => "{$basePath}/{$domain}/current/storage/logs/laravel.log",
                'nginx-access' => '/var/log/nginx/access.log',
                'nginx-error' => '/var/log/nginx/error.log',
                'supervisor-reverb' => "/var/log/supervisor/reverb-{$domain}.log",
                'supervisor-worker' => "/var/log/supervisor/worker-{$domain}.log",
            };

            $safePath = escapeshellarg($logPath);
            $output = $ssh->exec("tail -n {$n} {$safePath} 2>&1");
            $ssh->disconnect();

            return response()->json([
                'file' => $validated['file'],
                'path' => $logPath,
                'output' => $output,
            ]);
        } catch (Throwable $e) {
            return response()->json(['output' => "Error: {$e->getMessage()}", 'lines' => []]);
        }
    }

    public function createDatabase(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z][a-zA-Z0-9_]*$/'],
            'type' => ['required', 'string', 'in:mysql,postgresql'],
        ]);

        /** @var Database $database */
        $database = $request->user()->databases()->create([
            'server_id' => $site->server_id,
            'project_id' => $project->id,
            'name' => $validated['name'],
            'type' => $validated['type'],
            'status' => 'pending',
        ]);

        Bus::chain([
            new CreateDatabaseJob($database),
            new LinkDatabaseToSiteJob($database, $site),
        ])->dispatch();

        return back()->with('flash', ['message' => 'Database creation started. Credentials will be available shortly.']);
    }

    public function updateRepository(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'repository' => ['required', 'string', 'url', 'max:255'],
            'branch' => ['required', 'string', 'max:255'],
        ]);

        $site->update($validated);

        return back()->with('flash', ['message' => 'Repository settings updated.']);
    }
}
