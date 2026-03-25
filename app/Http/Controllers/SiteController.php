<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DeleteSite;
use App\Actions\LogActivity;
use App\Actions\ManageScheduler;
use App\Actions\ManageWorker;
use App\Actions\ScanProject;
use App\Actions\SetupDefaultEnvVars;
use App\Http\Requests\DeleteSiteRequest;
use App\Http\Requests\DeployFromPlanRequest;
use App\Http\Requests\StoreSiteRequest;
use App\Jobs\CreateDatabaseJob;
use App\Jobs\DeploySite;
use App\Jobs\DeployWordPress;
use App\Jobs\LinkDatabaseToSiteJob;
use App\Jobs\ProvisionSiteJob;
use App\Jobs\RequestSslCertificate;
use App\Models\Database;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\SourceProvider;
use App\Rules\ValidDomain;
use App\Services\SshService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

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

        $siteData = collect($validated)->only([
            'server_id', 'project_id', 'domain', 'type', 'php_version', 'repository', 'branch',
        ])->toArray();

        $site = $request->user()->sites()->create($siteData);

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

        // Connection info without sensitive fields — password fetched on-demand via DatabaseController::revealCredentials()
        $connectionInfo = null;
        $linkedDb = $site->linkedDatabase;

        if ($linkedDb) {
            $firstUser = $linkedDb->databaseUsers->first();

            if ($firstUser && $linkedDb->server) {
                $connectionInfo = [
                    'host' => $linkedDb->server->ip,
                    'port' => $linkedDb->type === 'mysql' ? '3306' : '5432',
                    'database' => $linkedDb->name,
                    'username' => $firstUser->username,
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

    public function destroy(Project $project, Site $site, DeleteSiteRequest $request): RedirectResponse
    {
        // Defense-in-depth: DeleteSiteRequest::authorize() already enforces SitePolicy::delete(),
        // but we keep this explicit check so the controller never relies solely on FormRequest auth.
        $this->authorize('delete', $site);

        app(DeleteSite::class)->execute($site, deleteDatabase: $request->boolean('delete_database'));

        return to_route('projects.show', $project);
    }

    public function updateWorkerSettings(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        if ($site->worker_enabled) {
            return back()->with('flash', ['message' => 'Stop the worker before changing settings.']);
        }

        $isLaravel = in_array($site->type, ['laravel', 'laravel-echo'], true);

        if ($isLaravel) {
            $validated = $request->validate([
                'worker_connection' => ['required', 'string', 'in:redis,database,sqs,beanstalkd'],
                'worker_queue' => ['required', 'string', 'max:255', 'regex:/^[a-zA-Z0-9_,\-]+$/'],
                'worker_tries' => ['required', 'integer', 'min:1', 'max:100'],
                'worker_timeout' => ['required', 'integer', 'min:0', 'max:86400'],
                'worker_sleep' => ['required', 'integer', 'min:0', 'max:60'],
            ]);
        } else {
            $validated = $request->validate([
                'worker_command' => ['required', 'string', 'max:500', 'regex:/^[^;&|`$()]+$/'],
            ]);
        }

        $site->update($validated);

        return back()->with('flash', ['message' => 'Worker settings saved.']);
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

        $records = dns_get_record($site->domain, DNS_A) ?: [];
        /** @var Server $siteServer */
        $siteServer = $site->server;
        $serverIp = $siteServer->ip;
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

        LogActivity::log('site.ssl_requested', $site, ['domain' => $site->domain]);

        RequestSslCertificate::dispatch($site);

        return back()->with('flash', ['message' => 'SSL certificate request started.']);
    }

    public function provision(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        LogActivity::log('site.provisioned', $site, ['domain' => $site->domain]);

        ProvisionSiteJob::dispatch($site);

        return back()->with('flash', ['message' => 'Site provisioning started.']);
    }

    public function settings(Project $project, Site $site): Response
    {
        $this->authorize('update', $site);

        $site->load(['server', 'linkedDatabase']);

        return Inertia::render('projects/sites/settings', [
            'project' => $project,
            'site' => $site,
            'linkedDatabase' => $site->linkedDatabase,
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
            /** @var Server $siteServer */
            $siteServer = $site->server;
            $validated['domain'] = $siteServer->ip;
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

    public function terminal(Project $project, Site $site): Response
    {
        $this->authorize('view', $site);

        $basePath = config('servctl.deploy_path', '/home/deploy');

        return Inertia::render('projects/sites/terminal', [
            'project' => $project,
            'site' => $site->load('server'),
            'initialCwd' => "{$basePath}/{$site->domain}/current",
        ]);
    }

    public function files(Project $project, Site $site): Response
    {
        $this->authorize('view', $site);

        $basePath = config('servctl.deploy_path', '/home/deploy');

        return Inertia::render('projects/sites/files', [
            'project' => $project,
            'site' => $site->load('server'),
            'basePath' => "{$basePath}/{$site->domain}",
        ]);
    }

    public function tailLog(Request $request, Project $project, Site $site, SshService $sshService): JsonResponse
    {
        $this->authorize('view', $site);

        $validated = $request->validate([
            'file' => ['required', 'string', 'in:laravel,nginx-access,nginx-error,supervisor-reverb,supervisor-worker'],
            'lines' => ['nullable', 'integer', 'min:10', 'max:500'],
        ]);

        /** @var Server $server */
        $server = $site->server;
        $ssh = $sshService->connectToServer($server, 10);

        if (! $ssh) {
            return response()->json(['output' => 'SSH connection failed.', 'lines' => []]);
        }

        $domain = $site->domain;
        $n = $validated['lines'] ?? 100;
        $basePath = config('servctl.deploy_path', '/home/deploy');

        $logPath = match ((string) $validated['file']) {
            'laravel' => "{$basePath}/{$domain}/current/storage/logs/laravel.log",
            'nginx-access' => '/var/log/nginx/access.log',
            'nginx-error' => '/var/log/nginx/error.log',
            'supervisor-reverb' => "/var/log/supervisor/reverb-{$domain}.log",
            'supervisor-worker' => "/var/log/supervisor/worker-{$domain}.log",
            default => '',
        };

        $safePath = escapeshellarg($logPath);
        $output = $ssh->exec("tail -n {$n} {$safePath} 2>&1");
        $ssh->disconnect();

        return response()->json([
            'file' => $validated['file'],
            'path' => $logPath,
            'output' => $output,
        ]);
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

    public function showNew(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('sites/new/index', [
            'project' => $project,
        ]);
    }

    public function showGithub(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('sites/new/github', [
            'project' => $project,
            'servers' => $request->user()->servers()->latest()->get(),
            'sourceProviders' => $request->user()->sourceProviders()->latest()->get(),
        ]);
    }

    public function scanGithub(Request $request, Project $project, ScanProject $scanProject): RedirectResponse
    {
        $this->authorize('view', $project);

        $validated = $request->validate([
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()?->id)],
            'source_provider_id' => ['required', Rule::exists('source_providers', 'id')->where('user_id', $request->user()?->id)],
            'repository' => ['required', 'string', 'regex:/^[a-zA-Z0-9_.\-]+\/[a-zA-Z0-9_.\-]+$/'],
            'branch' => ['nullable', 'string'],
            'domain' => ['nullable', 'string'],
        ]);

        /** @var SourceProvider $sourceProvider */
        $sourceProvider = SourceProvider::findOrFail($validated['source_provider_id']);
        $authCloneUrl = "https://x-access-token:{$sourceProvider->token}@github.com/{$validated['repository']}.git";

        // Clone to temp dir and scan
        $tempDir = sys_get_temp_dir().'/servctl_github_'.uniqid('', true);
        if (! mkdir($tempDir, 0755, true)) {
            abort(500, 'Failed to create temporary directory for scanning.');
        }

        $branch = $validated['branch'] ?? 'main';
        $safeBranch = escapeshellarg($branch);
        $safeRepo = escapeshellarg($authCloneUrl);
        $safeTempDir = escapeshellarg($tempDir);

        try {
            exec("git clone --depth=1 -b {$safeBranch} {$safeRepo} {$safeTempDir} 2>/dev/null");

            $plan = $scanProject->execute($tempDir);
        } finally {
            if (is_dir($tempDir)) {
                File::deleteDirectory($tempDir);
            }
        }

        return redirect()->route('projects.sites.plan', $project)->with('plan_data', [
            'plan' => $plan->toArray(),
            'source' => [
                'type' => 'github',
                'source_provider_id' => $validated['source_provider_id'],
                'repository' => $validated['repository'],
                'branch' => $branch,
                'server_id' => $validated['server_id'],
                'domain' => $validated['domain'] ?? null,
            ],
        ]);
    }

    public function showPlan(Request $request, Project $project): Response|RedirectResponse
    {
        $this->authorize('view', $project);

        $planData = $request->session()->get('plan_data');

        if (! $planData) {
            return redirect()->route('projects.sites.new', $project);
        }

        return Inertia::render('sites/new/plan', [
            'project' => $project,
            'plan' => $planData['plan'],
            'source' => $planData['source'],
        ]);
    }

    public function deployFromPlan(DeployFromPlanRequest $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);

        $validated = $request->validated();

        $domain = $validated['domain'] ?? null;
        if (empty($domain)) {
            $server = Server::findOrFail($validated['server_id']);
            $domain = $server->ip;
        }

        /** @var Site $site */
        $site = $request->user()->sites()->create([
            'server_id' => $validated['server_id'],
            'project_id' => $project->id,
            'domain' => $domain,
            'type' => $validated['type'],
            'repository' => $this->resolveRepositoryUrl($validated),
            'branch' => $validated['branch'] ?? 'main',
            'source_type' => $validated['source_type'],
            'source_provider_id' => $validated['source_provider_id'] ?? null,
            'template_slug' => $validated['template_slug'] ?? null,
        ]);

        (new SetupDefaultEnvVars)->execute($site);

        // Store env vars from plan (skips keys already set by defaults)
        if (! empty($validated['env_vars']) && is_array($validated['env_vars'])) {
            foreach ($validated['env_vars'] as $key => $value) {
                if (is_string($key) && $key !== '') {
                    $site->environmentVariables()->create([
                        'key' => $key,
                        'value_encrypted' => Crypt::encryptString((string) $value),
                    ]);
                }
            }
        }

        $deployment = $site->deployments()->create([
            'branch' => $site->branch,
            'status' => 'pending',
        ]);

        if ($validated['type'] === 'wordpress') {
            DeployWordPress::dispatch($deployment);
        } else {
            Bus::chain([
                new ProvisionSiteJob($site),
                new DeploySite($deployment),
            ])->dispatch();
        }

        return to_route('projects.deployments.show', [$project, $site, $deployment])
            ->with('flash', ['message' => 'Deployment started!']);
    }

    /** @param array<string, mixed> $validated */
    private function resolveRepositoryUrl(array $validated): ?string
    {
        $repository = is_string($validated['repository'] ?? null) ? (string) $validated['repository'] : null;

        if ($repository === null) {
            return null;
        }

        if (
            $validated['source_type'] === 'github' &&
            ! str_starts_with($repository, 'https://') &&
            preg_match('/^[a-zA-Z0-9_.\-]+\/[a-zA-Z0-9_.\-]+$/', $repository)
        ) {
            return "https://github.com/{$repository}.git";
        }

        return $repository;
    }
}
