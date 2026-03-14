<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\RemoveMailDomain;
use App\Jobs\ProvisionMailAliasJob;
use App\Jobs\ProvisionMailboxJob;
use App\Jobs\ProvisionMailServerJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class MailTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_list_mail_domains(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mail.example.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->get(route('mail.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('mail/index')
            ->has('mailDomains', 1)
            ->where('mailDomains.0.id', $mailDomain->id)
        );
    }

    public function test_it_can_create_a_mail_domain_in_none_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'mail.example.com',
            'server_id' => $server->id,
            'mail_mode' => 'none',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mail_domains', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'domain' => 'mail.example.com',
            'mail_mode' => 'none',
            'status' => 'pending',
        ]);
    }

    public function test_it_can_create_a_mail_domain_in_standard_mode(): void
    {
        Bus::fake([ProvisionMailServerJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'mail.example.com',
            'server_id' => $server->id,
            'mail_mode' => 'standard',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mail_domains', [
            'user_id' => $user->id,
            'domain' => 'mail.example.com',
            'mail_mode' => 'standard',
            'status' => 'provisioning',
        ]);

        // DKIM should be auto-generated
        $mailDomain = MailDomain::where('domain', 'mail.example.com')->first();
        $this->assertNotNull($mailDomain->dkim_key);
        $this->assertNotNull($mailDomain->dkim_private_key_encrypted);

        Bus::assertDispatched(ProvisionMailServerJob::class);
    }

    public function test_it_can_view_mail_domain_detail(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mail.example.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->get(route('mail.show-domain', $mailDomain));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('mail/show-domain')
            ->has('mailDomain')
            ->where('mailDomain.id', $mailDomain->id)
        );
    }

    public function test_it_can_create_a_mailbox(): void
    {
        Bus::fake([ProvisionMailboxJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-mailbox', $mailDomain), [
            'email' => 'admin',
            'password' => 'securepassword123',
            'quota_mb' => 2048,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mailboxes', [
            'mail_domain_id' => $mailDomain->id,
            'email' => 'admin@example.com',
            'quota_mb' => 2048,
        ]);
    }

    public function test_it_blocks_mailbox_creation_in_none_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-mailbox', $mailDomain), [
            'email' => 'admin',
            'password' => 'securepassword123',
        ]);

        $response->assertForbidden();
    }

    public function test_it_can_create_a_mail_alias(): void
    {
        Bus::fake([ProvisionMailAliasJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-alias', $mailDomain), [
            'source' => 'info@example.com',
            'destination' => 'admin@example.com',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mail_aliases', [
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info@example.com',
            'destination' => 'admin@example.com',
        ]);
    }

    public function test_it_can_delete_a_mail_domain(): void
    {
        $this->app->bind(RemoveMailDomain::class, fn () => new class
        {
            public function execute(mixed $mailDomain): void {}
        });

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'delete-me.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-domain', $mailDomain));

        $response->assertRedirect(route('mail.index'));
        $this->assertDatabaseMissing('mail_domains', ['id' => $mailDomain->id]);
    }

    public function test_it_can_regenerate_dkim(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'dkim_key' => 'old-dkim-key',
            'dns_verified' => true,
        ]);

        $response = $this->actingAs($user)->post(route('mail.regenerate-dkim', $mailDomain));

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertNotEquals('old-dkim-key', $mailDomain->dkim_key);
        $this->assertFalse($mailDomain->dns_verified);
    }

    public function test_it_can_update_mail_mode(): void
    {
        Bus::fake([ProvisionMailServerJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->put(route('mail.update-mail-mode', $mailDomain), [
            'mail_mode' => 'standard',
        ]);

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertEquals('standard', $mailDomain->mail_mode->value);
        $this->assertNotNull($mailDomain->dkim_key);

        Bus::assertDispatched(ProvisionMailServerJob::class);
    }
}
