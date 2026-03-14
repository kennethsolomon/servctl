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

        if ($serverCount === 0) {
            return to_route('onboarding');
        }
        $siteCount = $user->sites()->count();
        $deploymentCount = Deployment::whereIn('site_id', $user->sites()->select('id'))->count();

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
            'serverCount' => $serverCount,
            'siteCount' => $siteCount,
            'deploymentCount' => $deploymentCount,
            'uptime' => $uptime,
            'recentServers' => $recentServers,
            'recentDeployments' => $recentDeployments,
        ]);
    }
}
