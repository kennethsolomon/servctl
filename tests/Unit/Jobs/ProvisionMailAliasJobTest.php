<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ProvisionMailAliasJob;
use App\Models\MailAlias;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProvisionMailAliasJobTest extends TestCase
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
        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@example.com',
            'destination' => 'user@example.com',
        ]);

        ProvisionMailAliasJob::dispatch($mailAlias);

        Queue::assertPushed(ProvisionMailAliasJob::class, function (ProvisionMailAliasJob $job) use ($mailAlias) {
            return $job->mailAlias->id === $mailAlias->id;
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
        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@example.com',
            'destination' => 'user@example.com',
        ]);

        $job = new ProvisionMailAliasJob($mailAlias);

        $this->assertSame($mailAlias->id, $job->mailAlias->id);
        $this->assertSame(60, $job->timeout);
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
        $mailAlias = MailAlias::create([
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@example.com',
            'destination' => 'user@example.com',
        ]);

        $job = new ProvisionMailAliasJob($mailAlias);

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(ProvisionMailAliasJob::class, $unserialized);
        $this->assertSame($mailAlias->id, $unserialized->mailAlias->id);
    }
}
