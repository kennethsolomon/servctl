<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDatabaseRequest;
use App\Models\Database;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DatabaseController extends Controller
{
    public function index(Request $request): Response
    {
        return Inertia::render('databases/index', [
            'databases' => $request->user()->databases()->with('server')->latest()->get(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('databases/create', [
            'servers' => $request->user()->servers()->latest()->get(),
        ]);
    }

    public function store(StoreDatabaseRequest $request): RedirectResponse
    {
        $request->user()->databases()->create($request->validated());

        return to_route('databases.index');
    }

    public function destroy(Database $database): RedirectResponse
    {
        $database->delete();

        return to_route('databases.index');
    }
}
