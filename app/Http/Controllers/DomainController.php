<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteDomain;
use App\Rules\ValidDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DomainController extends Controller
{
    public function index(Site $site): Response
    {
        $this->authorize('update', $site);

        return Inertia::render('sites/domains', [
            'site' => $site,
            'domains' => $site->domains()->latest()->get(),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'unique:site_domains,domain', new ValidDomain],
        ]);

        $site->domains()->create($validated);

        return back()->with('flash', ['message' => 'Domain added.']);
    }

    public function update(Request $request, Site $site, SiteDomain $siteDomain): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($siteDomain->site_id === $site->id, 404);

        $validated = $request->validate([
            'force_https' => ['sometimes', 'boolean'],
            'www_redirect' => ['sometimes', 'boolean'],
            'is_primary' => ['sometimes', 'boolean'],
        ]);

        if (($validated['is_primary'] ?? false) === true) {
            $site->domains()->where('id', '!=', $siteDomain->id)->update(['is_primary' => false]);
        }

        $siteDomain->update($validated);

        return back()->with('flash', ['message' => 'Domain updated.']);
    }

    public function destroy(Site $site, SiteDomain $siteDomain): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($siteDomain->site_id === $site->id, 404);

        $siteDomain->delete();

        return back()->with('flash', ['message' => 'Domain deleted.']);
    }
}
