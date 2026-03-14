<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SshKeyController extends Controller
{
    public function index(Request $request): Response
    {
        $servers = $request->user()
            ->servers()
            ->with('sshKey')
            ->latest()
            ->get();

        return Inertia::render('ssh-keys/index', [
            'servers' => $servers,
        ]);
    }
}
