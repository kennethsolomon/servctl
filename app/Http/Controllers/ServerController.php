<?php

namespace App\Http\Controllers;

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

class ServerController extends Controller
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
        return Inertia::render('servers/show', [
            'server' => $server->load(['sites', 'services', 'sshKey']),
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

    public function destroy(Server $server): RedirectResponse
    {
        $server->delete();

        return to_route('servers.index');
    }
}
