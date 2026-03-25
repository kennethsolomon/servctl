<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\DeleteSite;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Deployment;
use App\Models\Project;
use App\Models\Server;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ProjectController extends Controller
{
    public function index(Request $request): Response
    {
        $projects = $request->user()->projects()
            ->withCount(['sites', 'databases'])
            ->latest()
            ->get();

        $offlineServerIds = Server::where('status', 'offline')->pluck('id');

        $projects = $projects->map(function (Project $project) use ($offlineServerIds) {
            $latestDeployment = Deployment::whereIn(
                'site_id',
                $project->sites()->select('id')
            )->latest()->first();

            $hasOfflineServer = $offlineServerIds->isNotEmpty()
                && $project->sites()->whereIn('server_id', $offlineServerIds)->exists();

            return [
                'id' => $project->id,
                'name' => $project->name,
                'description' => $project->description,
                'status' => $project->status,
                'sites_count' => $project->sites_count,
                'databases_count' => $project->databases_count,
                'has_offline_server' => $hasOfflineServer,
                'latest_deployment' => $latestDeployment ? [
                    'status' => $latestDeployment->status,
                    'deployed_at' => $latestDeployment->deployed_at,
                    'created_at' => $latestDeployment->created_at,
                ] : null,
                'created_at' => $project->created_at,
            ];
        });

        return Inertia::render('projects/index', [
            'projects' => $projects,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('projects/create');
    }

    public function store(StoreProjectRequest $request): RedirectResponse
    {
        $project = $request->user()->projects()->create($request->validated());

        return to_route('projects.show', $project)
            ->with('flash', ['message' => 'Project created.']);
    }

    public function show(Project $project, Request $request): Response
    {
        $this->authorize('view', $project);

        $sites = $project->sites()->with('server')->latest()->get();

        $recentDeployments = Deployment::whereIn(
            'site_id',
            $project->sites()->select('id')
        )->with('site')->latest()->limit(10)->get();

        $databases = $project->databases()->with(['server', 'linkedSite'])->latest()->get();

        return Inertia::render('projects/show', [
            'project' => $project,
            'sites' => $sites,
            'recentDeployments' => $recentDeployments,
            'databases' => $databases,
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function edit(Project $project): Response
    {
        $this->authorize('update', $project);

        return Inertia::render('projects/edit', [
            'project' => $project,
        ]);
    }

    public function update(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('update', $project);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);

        $project->update($validated);

        return back()->with('flash', ['message' => 'Project updated.']);
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->authorize('delete', $project);

        // Clean up all sites under this project (handles SSH + database cleanup)
        $deleteSite = app(DeleteSite::class);

        foreach ($project->sites as $site) {
            $deleteSite->execute($site, deleteDatabase: true);
        }

        // Delete any remaining databases not linked to sites
        foreach ($project->databases as $database) {
            $database->databaseUsers()->delete();
            $database->delete();
        }

        $project->delete();

        return to_route('projects.index');
    }
}
