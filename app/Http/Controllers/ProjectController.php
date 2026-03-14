<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\LogActivity;
use App\Http\Requests\StoreProjectRequest;
use App\Models\Deployment;
use App\Models\Project;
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
            ->get()
            ->map(function (Project $project) {
                $latestDeployment = Deployment::whereIn(
                    'site_id',
                    $project->sites()->select('id')
                )->latest()->first();

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'description' => $project->description,
                    'repository' => $project->repository,
                    'status' => $project->status,
                    'sites_count' => $project->sites_count,
                    'databases_count' => $project->databases_count,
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

        LogActivity::log('project.created', $project, ['name' => $project->name]);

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
            'repository' => ['nullable', 'url', 'max:255'],
            'default_branch' => ['nullable', 'string', 'max:255'],
        ]);

        $project->update($validated);

        return back()->with('flash', ['message' => 'Project updated.']);
    }

    public function destroy(Project $project): RedirectResponse
    {
        $this->authorize('delete', $project);

        LogActivity::log('project.deleted', $project, ['name' => $project->name]);

        $project->delete();

        return to_route('projects.index');
    }
}
