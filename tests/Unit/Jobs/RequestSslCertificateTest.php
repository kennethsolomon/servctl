<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RequestSslCertificate;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class RequestSslCertificateTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        RequestSslCertificate::dispatch($site);

        Queue::assertPushed(RequestSslCertificate::class, function (RequestSslCertificate $job) use ($site) {
            return $job->site->id === $site->id;
        });
    }

    public function test_job_has_correct_site_property(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new RequestSslCertificate($site);

        $this->assertSame($site->id, $job->site->id);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create(['user_id' => $user->id, 'server_id' => $server->id]);

        $job = new RequestSslCertificate($site);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(RequestSslCertificate::class, $unserialized);
        $this->assertSame($site->id, $unserialized->site->id);
    }
}
