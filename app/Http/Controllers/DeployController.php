<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\DeploySite;
use App\Jobs\RollbackDeployment;
use App\Models\Deployment;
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
            ->with('site')
            ->latest()
            ->paginate(20);

        return Inertia::render('deployments/index', [
            'deployments' => $deployments,
        ]);
    }

    public function deploy(Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $deployment = $site->deployments()->create([
            'branch' => $site->branch,
            'status' => 'pending',
        ]);

        DeploySite::dispatch($deployment);

        return to_route('deployments.show', [$site, $deployment]);
    }

    public function show(Site $site, Deployment $deployment): Response
    {
        $this->authorize('view', $site);

        abort_unless($deployment->site_id === $site->id, 404);

        return Inertia::render('deployments/show', [
            'site' => $site->load('server'),
            'deployment' => $deployment,
        ]);
    }

    public function rollback(Site $site, Deployment $deployment): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($deployment->site_id === $site->id, 404);

        RollbackDeployment::dispatch($deployment);

        return back()->with('flash', ['message' => 'Rollback has been queued.']);
    }
}
