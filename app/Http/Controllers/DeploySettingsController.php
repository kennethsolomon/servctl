<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class DeploySettingsController extends Controller
{
    public function show(Project $project, Site $site): Response
    {
        $this->authorize('update', $site);

        return Inertia::render('projects/sites/deploy-settings', [
            'project' => $project,
            'site' => $site->load('server'),
            'webhookUrl' => url("/api/webhooks/github/{$site->id}"),
            'webhookSecret' => $site->webhook_secret ? '********' : null,
        ]);
    }

    public function update(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'deploy_script' => ['nullable', 'string', 'max:10000'],
            'linked_dirs' => ['nullable', 'array'],
            'linked_dirs.*' => ['string', 'max:255', 'regex:/^[a-zA-Z0-9_\-\/]+$/', 'not_regex:/\.\./'],
            'linked_files' => ['nullable', 'array'],
            'linked_files.*' => ['string', 'max:255', 'regex:/^[a-zA-Z0-9_\-\/\.]+$/', 'not_regex:/\.\./'],
        ]);

        $site->update($validated);

        return back()->with('flash', ['message' => 'Deploy settings updated.']);
    }

    public function regenerateWebhookSecret(Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $newSecret = Str::random(40);

        $site->update([
            'webhook_secret' => $newSecret,
        ]);

        return back()->with('flash', ['message' => 'Webhook secret regenerated.', 'webhookSecret' => $newSecret]);
    }
}
