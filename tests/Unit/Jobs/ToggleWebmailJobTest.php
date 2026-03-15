<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ToggleWebmailJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ToggleWebmailJobTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched_with_enable_true(): void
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

        ToggleWebmailJob::dispatch($mailDomain, true);

        Queue::assertPushed(ToggleWebmailJob::class, function (ToggleWebmailJob $job) use ($mailDomain) {
            return $job->mailDomain->id === $mailDomain->id && $job->enable === true;
        });
    }

    public function test_job_can_be_dispatched_with_enable_false(): void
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

        ToggleWebmailJob::dispatch($mailDomain, false);

        Queue::assertPushed(ToggleWebmailJob::class, function (ToggleWebmailJob $job) use ($mailDomain) {
            return $job->mailDomain->id === $mailDomain->id && $job->enable === false;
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

        $job = new ToggleWebmailJob($mailDomain, false);

        $this->assertSame($mailDomain->id, $job->mailDomain->id);
        $this->assertFalse($job->enable);
        $this->assertSame(300, $job->timeout);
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

        $job = new ToggleWebmailJob($mailDomain, false);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(ToggleWebmailJob::class, $unserialized);
        $this->assertSame($mailDomain->id, $unserialized->mailDomain->id);
        $this->assertFalse($unserialized->enable);
    }
}
