<?php

namespace App\Http\Controllers;

use App\Actions\ManageScheduler;
use App\Actions\ManageWorker;
use App\Http\Requests\StoreSiteRequest;
use App\Jobs\ProvisionSiteJob;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SiteController extends Controller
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
        $site = $request->user()->sites()->create($request->validated());

        ProvisionSiteJob::dispatch($site);

        return to_route('sites.show', $site);
    }

    public function show(Site $site): Response
    {
        return Inertia::render('sites/show', [
            'site' => $site->load(['server', 'deployments' => fn ($q) => $q->latest()->limit(10)]),
        ]);
    }

    public function destroy(Site $site): RedirectResponse
    {
        $site->delete();

        return to_route('sites.index');
    }

    public function startWorker(Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $manageWorker->start($site);

        return back()->with('flash', ['message' => 'Queue worker started.']);
    }

    public function stopWorker(Site $site, ManageWorker $manageWorker): RedirectResponse
    {
        $manageWorker->stop($site);

        return back()->with('flash', ['message' => 'Queue worker stopped.']);
    }

    public function enableScheduler(Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $manageScheduler->enable($site);

        return back()->with('flash', ['message' => 'Scheduler enabled.']);
    }

    public function disableScheduler(Site $site, ManageScheduler $manageScheduler): RedirectResponse
    {
        $manageScheduler->disable($site);

        return back()->with('flash', ['message' => 'Scheduler disabled.']);
    }

    public function provision(Site $site): RedirectResponse
    {
        ProvisionSiteJob::dispatch($site);

        return back()->with('flash', ['message' => 'Site provisioning started.']);
    }
}
