<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\RequestDomainSslCertificate;
use App\Models\Project;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Rules\ValidDomain;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DomainController extends Controller
{
    public function index(Project $project, Site $site): Response
    {
        $this->authorize('update', $site);

        return Inertia::render('projects/sites/domains', [
            'project' => $project,
            'site' => $site,
            'domains' => $site->domains()->latest()->get(),
        ]);
    }

    public function store(Request $request, Project $project, Site $site): RedirectResponse
    {
        $this->authorize('update', $site);

        $validated = $request->validate([
            'domain' => ['required', 'string', 'max:255', 'unique:site_domains,domain', new ValidDomain],
        ]);

        $site->domains()->create($validated);

        return back()->with('flash', ['message' => 'Domain added.']);
    }

    public function update(Request $request, Project $project, Site $site, SiteDomain $siteDomain): RedirectResponse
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

    public function requestSsl(Project $project, Site $site, SiteDomain $siteDomain): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($siteDomain->site_id === $site->id, 404);

        if (filter_var($siteDomain->domain, FILTER_VALIDATE_IP) !== false) {
            return back()->with('flash', ['message' => 'SSL certificates cannot be requested for IP addresses.']);
        }

        $siteDomain->update(['ssl_status' => 'pending']);

        RequestDomainSslCertificate::dispatch($siteDomain);

        return back()->with('flash', ['message' => 'SSL certificate request initiated.']);
    }

    public function destroy(Project $project, Site $site, SiteDomain $siteDomain): RedirectResponse
    {
        $this->authorize('update', $site);

        abort_unless($siteDomain->site_id === $site->id, 404);

        $siteDomain->delete();

        return back()->with('flash', ['message' => 'Domain deleted.']);
    }
}
