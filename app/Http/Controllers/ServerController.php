<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreServerRequest;
use App\Models\Server;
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

    public function store(StoreServerRequest $request): RedirectResponse
    {
        $request->user()->servers()->create($request->validated());

        return to_route('servers.index');
    }

    public function show(Server $server): Response
    {
        return Inertia::render('servers/show', [
            'server' => $server->load(['sites', 'services']),
        ]);
    }

    public function destroy(Server $server): RedirectResponse
    {
        $server->delete();

        return to_route('servers.index');
    }
}
