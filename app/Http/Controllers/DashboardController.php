<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Deployment;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class DashboardController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $user = $request->user();

        $serverCount = $user->servers()->count();
        $projectCount = $user->projects()->count();

        if ($serverCount === 0 && $projectCount === 0 && ! $request->session()->get('onboarding_completed')) {
            return to_route('onboarding');
        }
        $siteCount = $user->sites()->count();
        $deploymentCount = Deployment::whereIn('site_id', $user->sites()->select('id'))->count();

        $recentProjects = $user->projects()
            ->withCount('sites')
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($project) {
                $latestDeployment = Deployment::whereIn(
                    'site_id',
                    $project->sites()->select('id')
                )->latest()->first();

                return [
                    'id' => $project->id,
                    'name' => $project->name,
                    'status' => $project->status,
                    'sites_count' => $project->sites_count,
                    'latest_deployment' => $latestDeployment ? [
                        'status' => $latestDeployment->status,
                        'deployed_at' => $latestDeployment->deployed_at,
                        'created_at' => $latestDeployment->created_at,
                    ] : null,
                ];
            });

        $recentServers = $user->servers()
            ->latest()
            ->limit(5)
            ->get()
            ->map(function ($server) {
                $latestMetric = $server->metrics()->latest('recorded_at')->first();

                return [
                    'id' => $server->id,
                    'name' => $server->name,
                    'ip' => $server->ip,
                    'status' => $server->status,
                    'region' => $server->region,
                    'cpu' => $server->cpu,
                    'ram' => $server->ram,
                    'cpu_usage' => $latestMetric?->cpu_percent,
                    'ram_usage' => $latestMetric?->ram_percent,
                ];
            });

        $recentDeployments = Deployment::whereIn('site_id', $user->sites()->select('id'))
            ->with('site')
            ->latest()
            ->limit(5)
            ->get();

        $onlineCount = $user->servers()->where('status', 'online')->count();
        $uptime = $serverCount > 0
            ? round(($onlineCount / $serverCount) * 100, 1)
            : null;

        return Inertia::render('dashboard', [
            'projectCount' => $projectCount,
            'serverCount' => $serverCount,
            'siteCount' => $siteCount,
            'deploymentCount' => $deploymentCount,
            'uptime' => $uptime,
            'recentProjects' => $recentProjects,
            'recentServers' => $recentServers,
            'recentDeployments' => $recentDeployments,
        ]);
    }
}
