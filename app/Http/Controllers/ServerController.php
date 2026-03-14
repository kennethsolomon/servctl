<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\CheckServiceStatus;
use App\Actions\GenerateSshKeyPair;
use App\Actions\TestServerConnection;
use App\Http\Requests\StoreServerRequest;
use App\Jobs\BootstrapServer;
use App\Models\Server;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ServerController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('servers/index', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('servers/create');
    }

    public function store(StoreServerRequest $request, GenerateSshKeyPair $generateSshKeyPair): RedirectResponse
    {
        $server = $request->user()->servers()->create($request->validated());

        $generateSshKeyPair->handle($server);

        return to_route('servers.show', $server);
    }

    public function show(Server $server): Response
    {
        $latestMetric = $server->metrics()->latest('recorded_at')->first();

        $serverData = $server->load(['sites', 'services', 'sshKey']);

        if ($latestMetric) {
            $serverData->cpu_usage = $latestMetric->cpu_percent;
            $serverData->ram_usage = $latestMetric->ram_percent;
            $serverData->disk_usage = $latestMetric->disk_percent;
        }

        return Inertia::render('servers/show', [
            'server' => $serverData,
        ]);
    }

    public function testConnection(Server $server, TestServerConnection $testServerConnection): JsonResponse
    {
        $result = $testServerConnection->handle($server);

        return response()->json($result);
    }

    public function bootstrap(Server $server): RedirectResponse
    {
        BootstrapServer::dispatch($server);

        return back()->with('flash', ['message' => 'Server bootstrap has been queued.']);
    }

    public function metrics(Server $server): JsonResponse
    {
        $metrics = $server->metrics()
            ->latest('recorded_at')
            ->limit(60)
            ->get();

        return response()->json($metrics);
    }

    public function refreshServices(Server $server, CheckServiceStatus $checkServiceStatus): RedirectResponse
    {
        $checkServiceStatus->handle($server);

        return back()->with('flash', ['message' => 'Service statuses refreshed.']);
    }

    public function destroy(Server $server): RedirectResponse
    {
        $server->delete();

        return to_route('servers.index');
    }
}
