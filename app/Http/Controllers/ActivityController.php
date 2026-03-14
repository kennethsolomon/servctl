<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ActivityController extends Controller
{
    public function index(Request $request): Response
    {
        $activities = $request->user()
            ->activityLogs()
            ->with('subject')
            ->latest()
            ->limit(50)
            ->get();

        return Inertia::render('activity/index', [
            'activities' => $activities,
        ]);
    }
}
