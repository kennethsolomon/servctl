<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\EnvironmentVariable;
use App\Models\Project;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Inertia\Inertia;
use Inertia\Response;

final class EnvController extends Controller
{
    public function index(Project $project, Site $site): Response
    {
        $this->authorize('update', $site);

        $envVars = $site->environmentVariables->map(fn (EnvironmentVariable $var) => [
            'id' => $var->id,
            'key' => $var->key,
            'value' => Crypt::decryptString($var->value_encrypted),
        ]);

        return Inertia::render('projects/sites/env', [
            'project' => $project,
            'site' => $site,
            'envVars' => $envVars,
        ]);
    }

    public function store(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'key' => ['required', 'string', 'max:255'],
            'value' => ['required', 'string'],
        ]);

        $site->environmentVariables()->create([
            'key' => $validated['key'],
            'value_encrypted' => Crypt::encryptString($validated['value']),
        ]);

        return back()->with('flash', ['message' => 'Environment variable added.']);
    }

    public function update(Request $request, Project $project, Site $site, EnvironmentVariable $environmentVariable): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($environmentVariable->site_id === $site->id, 404);

        $validated = $request->validate([
            'value' => ['required', 'string'],
        ]);

        $environmentVariable->update([
            'value_encrypted' => Crypt::encryptString($validated['value']),
        ]);

        return back()->with('flash', ['message' => 'Environment variable updated.']);
    }

    public function destroy(Project $project, Site $site, EnvironmentVariable $environmentVariable): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($environmentVariable->site_id === $site->id, 404);

        $environmentVariable->delete();

        return back()->with('flash', ['message' => 'Environment variable deleted.']);
    }

    public function bulkStore(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'content' => ['required', 'string'],
        ]);

        $lines = array_filter(
            array_map(trim(...), explode("\n", (string) $validated['content'])),
            fn (string $line): bool => $line !== '' && ! str_starts_with($line, '#'),
        );

        foreach ($lines as $line) {
            $separatorPos = strpos($line, '=');
            if ($separatorPos === false) {
                continue;
            }

            $key = trim(substr($line, 0, $separatorPos));
            $value = trim(substr($line, $separatorPos + 1));

            if ($key === '') {
                continue;
            }

            $site->environmentVariables()->updateOrCreate(
                ['key' => $key],
                ['value_encrypted' => Crypt::encryptString($value)],
            );
        }

        return back()->with('flash', ['message' => 'Environment variables updated.']);
    }
}
