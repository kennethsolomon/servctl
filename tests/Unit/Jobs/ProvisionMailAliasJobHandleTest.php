<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\ProvisionMailAlias;
use App\Jobs\ProvisionMailAliasJob;
use App\Models\MailAlias;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery;
use Tests\TestCase;

final class ProvisionMailAliasJobHandleTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_calls_provision_mail_alias_action(): void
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

        $mockAction = Mockery::mock(ProvisionMailAlias::class);
        $mockAction->shouldReceive('execute')
            ->with(Mockery::on(fn (MailAlias $alias) => $alias->id === $mailAlias->id))
            ->once();

        $this->instance(ProvisionMailAlias::class, $mockAction);

        $job = new ProvisionMailAliasJob($mailAlias);
        app()->call([$job, 'handle']);
    }
}
