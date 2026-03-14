<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Site;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

final class DeploySettingsController extends Controller
{
    public function show(Site $site): Response
    {
        return Inertia::render('sites/deploy-settings', [
            'site' => $site->load('server'),
            'webhookUrl' => url("/api/webhooks/github/{$site->id}"),
            'webhookSecret' => $site->webhook_secret,
        ]);
    }

    public function update(Request $request, Site $site): RedirectResponse
    {
        $validated = $request->validate([
            'deploy_script' => ['nullable', 'string', 'max:10000'],
            'linked_dirs' => ['nullable', 'array'],
            'linked_dirs.*' => ['string', 'max:255'],
            'linked_files' => ['nullable', 'array'],
            'linked_files.*' => ['string', 'max:255'],
        ]);

        $site->update($validated);

        return back()->with('flash', ['message' => 'Deploy settings updated.']);
    }

    public function regenerateWebhookSecret(Site $site): RedirectResponse
    {
        $site->update([
            'webhook_secret' => Str::random(40),
        ]);

        return back()->with('flash', ['message' => 'Webhook secret regenerated.']);
    }
}
