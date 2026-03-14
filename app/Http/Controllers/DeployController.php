<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LogActivity;
use App\Jobs\DeploySite;
use App\Jobs\RollbackDeployment;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DeployController extends Controller
{
    public function index(Request $request): Response
    {
        $deployments = Deployment::whereIn('site_id', $request->user()->sites()->select('id'))
            ->with('site:id,domain,project_id,server_id,ssl_status')
            ->latest()
            ->paginate(20);

        return Inertia::render('deployments/index', [
            'deployments' => $deployments,
        ]);
    }

    public function deploy(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $deployment = $site->deployments()->create([
            'branch' => $site->branch,
            'status' => 'pending',
        ]);

        DeploySite::dispatch($deployment);

        LogActivity::log('site.deployed', $site, ['domain' => $site->domain, 'branch' => $site->branch]);

        return to_route('projects.deployments.show', [$project, $site, $deployment]);
    }

    public function show(Project $project, Site $site, Deployment $deployment): Response
    {
        $this->authorize('view', $site);

        abort_unless($deployment->site_id === $site->id, 404);

        return Inertia::render('projects/deployments/show', [
            'project' => $project,
            'site' => $site->load('server'),
            'deployment' => $deployment,
        ]);
    }

    public function rollback(Project $project, Site $site, Deployment $deployment): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($deployment->site_id === $site->id, 404);

        RollbackDeployment::dispatch($deployment);

        LogActivity::log('site.rollback', $site, ['domain' => $site->domain, 'deployment_id' => $deployment->id]);

        return back()->with('flash', ['message' => 'Rollback has been queued.']);
    }
}
