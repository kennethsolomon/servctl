<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Jobs\DeploySite;
use App\Models\Site;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class WebhookController extends Controller
{
    public function github(Request $request, Site $site): JsonResponse
    {
        if (! $site->webhook_secret) {
            return response()->json(['message' => 'Webhook not configured.'], 403);
        }

        $signature = $request->header('X-Hub-Signature-256');

        if (! $signature) {
            return response()->json(['message' => 'Missing signature.'], 403);
        }

        $expectedSignature = 'sha256='.hash_hmac('sha256', $request->getContent(), $site->webhook_secret);

        if (! hash_equals($expectedSignature, $signature)) {
            return response()->json(['message' => 'Invalid signature.'], 403);
        }

        $payload = $request->all();
        $ref = $payload['ref'] ?? '';
        $branch = $site->branch ?? 'main';

        if ($ref !== "refs/heads/{$branch}") {
            return response()->json(['message' => 'Push is not for the configured branch.']);
        }

        $deployment = $site->deployments()->create([
            'branch' => $branch,
            'status' => 'pending',
            'commit_hash' => $payload['head_commit']['id'] ?? null,
        ]);

        DeploySite::dispatch($deployment);

        return response()->json(['message' => 'Deployment queued.', 'deployment_id' => $deployment->id]);
    }
}
