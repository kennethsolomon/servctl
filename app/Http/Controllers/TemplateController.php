<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Templates\TemplateRegistry;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

final class TemplateController extends Controller
{
    public function index(Request $request, Project $project): Response
    {
        $this->authorize('view', $project);

        return Inertia::render('sites/new/templates', [
            'project' => $project,
            'servers' => $request->user()->servers()->latest()->get(),
            'templates' => array_map(fn ($t) => $t->toArray(), TemplateRegistry::all()),
        ]);
    }

    public function scan(Request $request, Project $project): RedirectResponse
    {
        $this->authorize('view', $project);

        $validSlugs = array_map(fn ($t) => $t->slug(), TemplateRegistry::all());

        $validated = $request->validate([
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()?->id)],
            'template_slug' => ['required', 'string', 'in:'.implode(',', $validSlugs)],
            'domain' => ['nullable', 'string'],
        ]);

        $template = TemplateRegistry::find($validated['template_slug']);

        abort_unless($template !== null, 404);

        $plan = $template->toDeploymentPlan();

        return redirect()->route('projects.sites.plan', $project)->with('plan_data', [
            'plan' => $plan->toArray(),
            'source' => [
                'type' => 'template',
                'template_slug' => $validated['template_slug'],
                'server_id' => $validated['server_id'],
                'domain' => $validated['domain'] ?? null,
                'template' => $template->toArray(),
            ],
        ]);
    }
}
