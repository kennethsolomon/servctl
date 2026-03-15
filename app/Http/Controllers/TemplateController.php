<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\ScanProject;
use App\Models\Project;
use App\Templates\TemplateRegistry;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Validation\Rule;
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

    public function scan(Request $request, Project $project, ScanProject $scanProject): Response
    {
        $this->authorize('view', $project);

        $validSlugs = array_map(fn ($t) => $t->slug(), TemplateRegistry::all());

        $validated = $request->validate([
            'server_id' => ['required', Rule::exists('servers', 'id')->where('user_id', $request->user()?->id)],
            'template_slug' => ['required', 'string', 'in:'.implode(',', $validSlugs)],
            'domain' => ['nullable', 'string'],
        ]);

        $template = TemplateRegistry::find($validated['template_slug']);

        // Create a temp dir with minimal markers for the scanner
        $tempDir = sys_get_temp_dir().'/servctl_template_'.uniqid('', true);
        if (! mkdir($tempDir, 0755, true)) {
            abort(500, 'Failed to create temporary directory for scanning.');
        }

        try {
            // For WordPress, place wp-config-sample.php so scanner detects it
            if ($validated['template_slug'] === 'wordpress') {
                file_put_contents($tempDir.'/wp-config-sample.php', '<?php');
            }

            $plan = $scanProject->execute($tempDir);
        } finally {
            if (is_dir($tempDir)) {
                File::deleteDirectory($tempDir);
            }
        }

        return Inertia::render('sites/new/plan', [
            'project' => $project,
            'plan' => $plan->toArray(),
            'source' => [
                'type' => 'template',
                'template_slug' => $validated['template_slug'],
                'server_id' => $validated['server_id'],
                'domain' => $validated['domain'] ?? null,
                'template' => $template?->toArray(),
            ],
        ]);
    }
}
