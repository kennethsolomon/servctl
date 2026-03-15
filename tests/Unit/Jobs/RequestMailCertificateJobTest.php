<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\RequestMailCertificateJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class RequestMailCertificateJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);

        RequestMailCertificateJob::dispatch($mailDomain);

        Queue::assertPushed(RequestMailCertificateJob::class, function (RequestMailCertificateJob $job) use ($mailDomain) {
            return $job->mailDomain->id === $mailDomain->id;
        });
    }

    public function test_job_has_correct_properties(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);

        $job = new RequestMailCertificateJob($mailDomain);

        $this->assertSame($mailDomain->id, $job->mailDomain->id);
        $this->assertSame(180, $job->timeout);
        $this->assertSame(1, $job->tries);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);

        $job = new RequestMailCertificateJob($mailDomain);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(RequestMailCertificateJob::class, $unserialized);
        $this->assertSame($mailDomain->id, $unserialized->mailDomain->id);
    }
}
