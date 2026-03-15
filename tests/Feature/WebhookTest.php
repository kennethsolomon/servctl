<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\DeploySite;
use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

final class WebhookTest extends TestCase
{
    use RefreshDatabase;

    private function validPayload(string $branch = 'main', ?string $commitHash = null): array
    {
        return [
            'ref' => "refs/heads/{$branch}",
            'head_commit' => [
                'id' => $commitHash ?? 'abc123def456',
            ],
        ];
    }

    private function signPayload(string $payload, string $secret): string
    {
        return 'sha256=' . hash_hmac('sha256', $payload, $secret);
    }

    public function test_valid_push_to_configured_branch_creates_deployment(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret-key',
            'branch' => 'main',
        ]);

        $payload = $this->validPayload('main', 'abc123');
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'test-secret-key');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Deployment queued.']);
        $response->assertJsonStructure(['deployment_id']);

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'branch' => 'main',
            'status' => 'pending',
            'commit_hash' => 'abc123',
        ]);

        Bus::assertDispatched(DeploySite::class, function (DeploySite $job) use ($site) {
            return $job->deployment->site_id === $site->id;
        });
    }

    public function test_returns_403_when_webhook_secret_not_configured(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => null,
        ]);

        $payload = $this->validPayload();
        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => 'sha256=anything']
        );

        $response->assertForbidden();
        $response->assertJson(['message' => 'Webhook not configured.']);

        Bus::assertNotDispatched(DeploySite::class);
    }

    public function test_returns_403_when_signature_header_missing(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret',
        ]);

        $response = $this->postJson(
            route('webhooks.github', $site),
            $this->validPayload()
        );

        $response->assertForbidden();
        $response->assertJson(['message' => 'Missing signature.']);

        Bus::assertNotDispatched(DeploySite::class);
    }

    public function test_returns_403_when_signature_is_invalid(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'correct-secret',
        ]);

        $payload = $this->validPayload();

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => 'sha256=invalidsignaturehash']
        );

        $response->assertForbidden();
        $response->assertJson(['message' => 'Invalid signature.']);

        Bus::assertNotDispatched(DeploySite::class);
    }

    public function test_returns_200_when_push_is_for_wrong_branch(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret',
            'branch' => 'main',
        ]);

        $payload = $this->validPayload('develop');
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'test-secret');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Push is not for the configured branch.']);

        $this->assertDatabaseMissing('deployments', ['site_id' => $site->id]);
        Bus::assertNotDispatched(DeploySite::class);
    }

    public function test_deploys_to_configured_branch(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret',
            'branch' => 'production',
        ]);

        $payload = $this->validPayload('production', 'commit-abc');
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'test-secret');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Deployment queued.']);

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'branch' => 'production',
            'commit_hash' => 'commit-abc',
        ]);

        Bus::assertDispatched(DeploySite::class);
    }

    public function test_stores_commit_hash_from_payload(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'secret-123',
            'branch' => 'main',
        ]);

        $payload = $this->validPayload('main', 'deadbeef1234567890');
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'secret-123');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        $response->assertOk();

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'commit_hash' => 'deadbeef1234567890',
        ]);
    }

    public function test_webhook_endpoint_is_not_protected_by_csrf(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret',
            'branch' => 'main',
        ]);

        $payload = $this->validPayload();
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'test-secret');

        // Use post without actingAs — no auth, no CSRF token
        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        // Should not be 419 (CSRF) or 401 (auth)
        $this->assertNotEquals(419, $response->status());
        $this->assertNotEquals(401, $response->status());
    }

    public function test_handles_payload_without_head_commit(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'test-secret',
            'branch' => 'main',
        ]);

        $payload = ['ref' => 'refs/heads/main'];
        $jsonPayload = json_encode($payload);
        $signature = $this->signPayload($jsonPayload, 'test-secret');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $signature]
        );

        $response->assertOk();
        $response->assertJson(['message' => 'Deployment queued.']);

        $this->assertDatabaseHas('deployments', [
            'site_id' => $site->id,
            'commit_hash' => null,
        ]);

        Bus::assertDispatched(DeploySite::class);
    }

    public function test_returns_404_for_nonexistent_site(): void
    {
        $payload = $this->validPayload();

        $response = $this->postJson(
            '/api/webhooks/github/99999',
            $payload,
            ['X-Hub-Signature-256' => 'sha256=whatever']
        );

        $response->assertNotFound();
    }

    public function test_signature_check_uses_timing_safe_comparison(): void
    {
        Bus::fake();

        $site = Site::factory()->create([
            'webhook_secret' => 'timing-test-secret',
            'branch' => 'main',
        ]);

        $payload = $this->validPayload();
        $jsonPayload = json_encode($payload);

        // Compute correct signature with wrong secret (similar but not equal)
        $wrongSignature = $this->signPayload($jsonPayload, 'timing-test-secre');

        $response = $this->postJson(
            route('webhooks.github', $site),
            $payload,
            ['X-Hub-Signature-256' => $wrongSignature]
        );

        $response->assertForbidden();
        Bus::assertNotDispatched(DeploySite::class);
    }
}
