<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ManageScheduler;
use App\Actions\ManageWorker;
use App\Actions\SetupDefaultEnvVars;
use App\Http\Requests\StoreSiteRequest;
use App\Rules\ValidDomain;
use App\Jobs\DeploySite;
use App\Jobs\ProvisionSiteJob;
use App\Jobs\RequestSslCertificate;
use App\Models\Server;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SiteController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('sites/index', [
            'sites' => $request->user()->sites()->with('server')->latest()->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('sites/create', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function store(StoreSiteRequest $request): RedirectResponse
    {
        $validated = $request->validated();

        if (empty($validated['domain'])) {
            $server = Server::findOrFail($validated['server_id']);
            $validated['domain'] = $server->ip;
        }

        $site = $request->user()->sites()->create($validated);

        (new SetupDefaultEnvVars)->execute($site);

        ProvisionSiteJob::dispatch($site);

        if ($site->repository) {
            $deployment = $site->deployments()->create([
                'branch' => $site->branch ?? 'main',
                'status' => 'pending',
            ]);

            DeploySite::dispatch($deployment);

            return to_route('deployments.show', [$site, $deployment])
                ->with('flash', ['message' => 'Site created and first deployment started!']);
        }

        return to_route('sites.show', $site)
            ->with('flash', ['message' => 'Site created. Add a repository and deploy when ready.']);
    }

    public function show(Site $site): Response
    {
        $this->authorize('view', $site);

        return Inertia::render('sites/show', [
            'site' => $site->load(['server', 'deployments' => fn ($q) => $q->latest()->limit(10)]),
        ]);
    }

    public function destroy(Site $site): RedirectResponse
    {
        $this->authorize('delete', $site);

        $site->delete();

        return to_route('sites.index');
    }

    public function startWorker(Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageWorker->start($site);

        return back()->with('flash', ['message' => 'Queue worker started.']);
    }

    public function stopWorker(Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageWorker->stop($site);

        return back()->with('flash', ['message' => 'Queue worker stopped.']);
    }

    public function enableScheduler(Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageScheduler->enable($site);

        return back()->with('flash', ['message' => 'Scheduler enabled.']);
    }

    public function disableScheduler(Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $this->authorize('update', $site);

        $manageScheduler->disable($site);

        return back()->with('flash', ['message' => 'Scheduler disabled.']);
    }

    public function checkDns(Site $site): RedirectResponse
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

    public function requestSsl(Site $site): RedirectResponse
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

    public function provision(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        ProvisionSiteJob::dispatch($site);

        return back()->with('flash', ['message' => 'Site provisioning started.']);
    }

    public function settings(Site $site): Response
    {
        $this->authorize('update', $site);

        return Inertia::render('sites/settings', [
            'site' => $site->load('server'),
        ]);
    }

    public function updateSettings(Request $request, Site $site): RedirectResponse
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

        // Reset DNS/SSL state if domain changed
        if ($validated['domain'] !== $site->domain) {
            $validated['dns_verified'] = false;
            $validated['ssl_status'] = 'none';
        }

        $site->update($validated);

        return back()->with('flash', ['message' => 'Site settings updated.']);
    }

    public function updateRepository(Request $request, Site $site): RedirectResponse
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
