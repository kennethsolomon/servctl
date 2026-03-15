<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\ProvisionMailbox;
use App\Jobs\ProvisionMailboxJob;
use App\Models\MailDomain;
use App\Models\Mailbox;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class ProvisionMailboxJobHandleTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_calls_provision_mailbox_action(): void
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

        $mockAction = Mockery::mock(ProvisionMailbox::class);
        $mockAction->shouldReceive('execute')
            ->with(Mockery::on(fn (Mailbox $mb) => $mb->id === $mailbox->id))
            ->once();

        $this->instance(ProvisionMailbox::class, $mockAction);

        $job = new ProvisionMailboxJob($mailbox);
        app()->call([$job, 'handle']);
    }
}
