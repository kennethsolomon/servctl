<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Actions\JoinWaitlist;
use App\Http\Requests\StoreWaitlistRequest;
use App\Models\Waitlist;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class WaitlistController extends Controller
{
    public function store(StoreWaitlistRequest $request, JoinWaitlist $action): RedirectResponse
    {
        $action->handle(
            email: $request->string('email')->toString(),
            name: $request->string('name')->toString() ?: null,
        );

        return back()->with('waitlist_success', true);
    }

    public function join(Request $request, string $token): Response
    {
        abort_unless($request->hasValidSignature(), 403);

        $entry = Waitlist::where('invite_token', $token)
            ->whereNotNull('invited_at')
            ->first();

        abort_if($entry === null, 403);
        abort_if($entry->redeemed_at !== null, 410);

        session(['waitlist_invite_token' => $token]);

        return Inertia::render('join');
    }
}
