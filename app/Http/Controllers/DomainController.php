<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Site;
use App\Models\SiteDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DomainController extends Controller
{
    public function index(Site $site): Response
    {
        return Inertia::render('sites/domains', [
            'site' => $site,
            'domains' => $site->domains()->latest()->get(),
        ]);
    }

    public function store(Request $request, Site $site): RedirectResponse
    {
        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'unique:site_domains,domain'],
        ]);

        $site->domains()->create($validated);

        return back()->with('flash', ['message' => 'Domain added.']);
    }

    public function update(Request $request, Site $site, SiteDomain $siteDomain): RedirectResponse
    {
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
        $siteDomain->delete();

        return back()->with('flash', ['message' => 'Domain deleted.']);
    }
}
