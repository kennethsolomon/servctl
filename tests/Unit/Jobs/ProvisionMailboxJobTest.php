<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ProvisionMailboxJob;
use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProvisionMailboxJobTest extends TestCase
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
        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@example.com',
            'status' => 'pending',
        ]);

        ProvisionMailboxJob::dispatch($mailbox);

        Queue::assertPushed(ProvisionMailboxJob::class, function (ProvisionMailboxJob $job) use ($mailbox) {
            return $job->mailbox->id === $mailbox->id;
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
        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@example.com',
            'status' => 'pending',
        ]);

        $job = new ProvisionMailboxJob($mailbox);

        $this->assertSame($mailbox->id, $job->mailbox->id);
        $this->assertSame(120, $job->timeout);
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
        $mailbox = Mailbox::create([
            'mail_domain_id' => $mailDomain->id,
            'email' => 'user@example.com',
            'status' => 'pending',
        ]);

        $job = new ProvisionMailboxJob($mailbox);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(ProvisionMailboxJob::class, $unserialized);
        $this->assertSame($mailbox->id, $unserialized->mailbox->id);
    }
}
