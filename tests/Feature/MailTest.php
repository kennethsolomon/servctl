<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Actions\RemoveMailAlias;
use App\Actions\RemoveMailbox;
use App\Actions\RemoveMailDomain;
use App\Jobs\ProvisionMailAliasJob;
use App\Jobs\ProvisionMailboxJob;
use App\Jobs\ProvisionMailServerJob;
use App\Jobs\RequestMailCertificateJob;
use App\Jobs\ToggleSpamFilteringJob;
use App\Jobs\ToggleWebmailJob;
use App\Models\MailAlias;
use App\Models\Mailbox;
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

    // ── createDomain (render create form) ────────────────────────

    public function test_it_can_render_create_domain_page(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('mail.create-domain'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('mail/create-domain')
            ->has('servers')
        );
    }

    // ── storeDomain validation ───────────────────────────────────

    public function test_it_validates_store_domain_requires_domain(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'server_id' => $server->id,
            'mail_mode' => 'none',
        ]);

        $response->assertSessionHasErrors('domain');
    }

    public function test_it_validates_store_domain_requires_valid_domain_format(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'not a domain!!',
            'server_id' => $server->id,
            'mail_mode' => 'none',
        ]);

        $response->assertSessionHasErrors('domain');
    }

    public function test_it_validates_store_domain_requires_valid_server(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'example.com',
            'server_id' => 99999,
            'mail_mode' => 'none',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    public function test_it_validates_store_domain_requires_valid_mail_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'example.com',
            'server_id' => $server->id,
            'mail_mode' => 'invalid_mode',
        ]);

        $response->assertSessionHasErrors('mail_mode');
    }

    public function test_it_prevents_using_another_users_server_for_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherServer = Server::factory()->create(['user_id' => $otherUser->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'example.com',
            'server_id' => $otherServer->id,
            'mail_mode' => 'none',
        ]);

        $response->assertSessionHasErrors('server_id');
    }

    // ── showDomain authorization ─────────────────────────────────

    public function test_it_forbids_viewing_other_users_mail_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->get(route('mail.show-domain', $mailDomain));

        $response->assertForbidden();
    }

    // ── destroyDomain authorization ──────────────────────────────

    public function test_it_forbids_deleting_other_users_mail_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-domain', $mailDomain));

        $response->assertForbidden();
    }

    // ── verifyDns ────────────────────────────────────────────────

    public function test_it_can_verify_dns_records(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'verify-dns-test.com',
            'mail_mode' => 'standard',
            'dns_verified' => false,
        ]);

        $response = $this->actingAs($user)->post(route('mail.verify-dns', $mailDomain));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message');
    }

    public function test_verify_dns_returns_incomplete_for_nonexistent_domain(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'nonexistent-domain-xyz-test-12345.com',
            'mail_mode' => 'standard',
            'dns_verified' => false,
        ]);

        $response = $this->actingAs($user)->post(route('mail.verify-dns', $mailDomain));

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertFalse($mailDomain->dns_verified);

        $response->assertSessionHas('flash.message');
        $message = session('flash.message');
        $this->assertStringContainsString('DNS verification incomplete', $message);
    }

    public function test_verify_dns_checks_dkim_when_dkim_key_exists(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'nonexistent-domain-xyz-test-67890.com',
            'mail_mode' => 'standard',
            'dns_verified' => false,
            'dkim_key' => 'v=DKIM1; k=rsa; p=MIGfMA0GCSq...',
        ]);

        $response = $this->actingAs($user)->post(route('mail.verify-dns', $mailDomain));

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertFalse($mailDomain->dns_verified);

        $message = session('flash.message');
        $this->assertStringContainsString('DKIM', $message);
    }

    public function test_it_forbids_dns_verification_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'not-yours.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->post(route('mail.verify-dns', $mailDomain));

        $response->assertForbidden();
    }

    // ── regenerateDkim authorization ─────────────────────────────

    public function test_it_forbids_regenerating_dkim_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
            'dkim_key' => 'old-key',
        ]);

        $response = $this->actingAs($user)->post(route('mail.regenerate-dkim', $mailDomain));

        $response->assertForbidden();
    }

    // ── updateMailMode ───────────────────────────────────────────

    public function test_it_returns_back_when_updating_to_same_mail_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->put(route('mail.update-mail-mode', $mailDomain), [
            'mail_mode' => 'standard',
        ]);

        $response->assertRedirect();
    }

    public function test_it_validates_update_mail_mode_requires_valid_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->put(route('mail.update-mail-mode', $mailDomain), [
            'mail_mode' => 'invalid',
        ]);

        $response->assertSessionHasErrors('mail_mode');
    }

    public function test_it_forbids_updating_mail_mode_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->put(route('mail.update-mail-mode', $mailDomain), [
            'mail_mode' => 'standard',
        ]);

        $response->assertForbidden();
    }

    public function test_it_can_upgrade_mail_mode_to_full(): void
    {
        Bus::fake([ProvisionMailServerJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->put(route('mail.update-mail-mode', $mailDomain), [
            'mail_mode' => 'full',
        ]);

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertEquals('full', $mailDomain->mail_mode->value);
        $this->assertTrue($mailDomain->spam_filtering_enabled);

        Bus::assertDispatched(ProvisionMailServerJob::class);
    }

    // ── storeMailbox validation ──────────────────────────────────

    public function test_it_validates_mailbox_email_required(): void
    {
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
            'password' => 'securepassword123',
        ]);

        $response->assertSessionHasErrors('email');
    }

    public function test_it_validates_mailbox_password_min_length(): void
    {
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
            'password' => 'short',
        ]);

        $response->assertSessionHasErrors('password');
    }

    public function test_it_forbids_creating_mailbox_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-mailbox', $mailDomain), [
            'email' => 'admin',
            'password' => 'securepassword123',
        ]);

        $response->assertForbidden();
    }

    // ── destroyMailbox ───────────────────────────────────────────

    public function test_it_can_delete_a_mailbox(): void
    {
        $this->app->bind(RemoveMailbox::class, fn () => new class
        {
            public function execute(mixed $mailbox): void {}
        });

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'status' => 'active',
        ]);

        $mailbox = $mailDomain->mailboxes()->create([
            'email' => 'admin@example.com',
            'password_encrypted' => encrypt('password'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-mailbox', [$mailDomain, $mailbox]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Mailbox deleted.');
        $this->assertDatabaseMissing('mailboxes', ['id' => $mailbox->id]);
    }

    public function test_it_returns_404_when_deleting_mailbox_from_wrong_domain(): void
    {
        $this->app->bind(RemoveMailbox::class, fn () => new class
        {
            public function execute(mixed $mailbox): void {}
        });

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
        ]);

        $otherDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'other.com',
            'mail_mode' => 'standard',
        ]);

        $mailbox = $otherDomain->mailboxes()->create([
            'email' => 'admin@other.com',
            'password_encrypted' => encrypt('password'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-mailbox', [$mailDomain, $mailbox]));

        $response->assertNotFound();
    }

    public function test_it_forbids_deleting_mailbox_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $mailbox = $mailDomain->mailboxes()->create([
            'email' => 'admin@private.com',
            'password_encrypted' => encrypt('password'),
            'quota_mb' => 1024,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-mailbox', [$mailDomain, $mailbox]));

        $response->assertForbidden();
    }

    // ── storeAlias validation ────────────────────────────────────

    public function test_it_blocks_alias_creation_in_none_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-alias', $mailDomain), [
            'source' => 'info@example.com',
            'destination' => 'admin@example.com',
        ]);

        $response->assertForbidden();
    }

    public function test_it_validates_alias_source_required(): void
    {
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
            'destination' => 'admin@example.com',
        ]);

        $response->assertSessionHasErrors('source');
    }

    public function test_it_validates_alias_source_must_end_with_domain(): void
    {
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
            'source' => 'info@other.com',
            'destination' => 'admin@example.com',
        ]);

        $response->assertSessionHasErrors('source');
    }

    public function test_it_forbids_creating_alias_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-alias', $mailDomain), [
            'source' => 'info@private.com',
            'destination' => 'admin@example.com',
        ]);

        $response->assertForbidden();
    }

    // ── destroyAlias ─────────────────────────────────────────────

    public function test_it_can_delete_a_mail_alias(): void
    {
        $this->app->bind(RemoveMailAlias::class, fn () => new class
        {
            public function execute(mixed $mailAlias): void {}
        });

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
        ]);

        $alias = $mailDomain->mailAliases()->create([
            'source' => 'info@example.com',
            'destination' => 'admin@example.com',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-alias', [$mailDomain, $alias]));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Alias deleted.');
        $this->assertDatabaseMissing('mail_aliases', ['id' => $alias->id]);
    }

    public function test_it_returns_404_when_deleting_alias_from_wrong_domain(): void
    {
        $this->app->bind(RemoveMailAlias::class, fn () => new class
        {
            public function execute(mixed $mailAlias): void {}
        });

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
        ]);

        $otherDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'other.com',
            'mail_mode' => 'standard',
        ]);

        $alias = $otherDomain->mailAliases()->create([
            'source' => 'info@other.com',
            'destination' => 'admin@other.com',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-alias', [$mailDomain, $alias]));

        $response->assertNotFound();
    }

    public function test_it_forbids_deleting_alias_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $alias = $mailDomain->mailAliases()->create([
            'source' => 'info@private.com',
            'destination' => 'admin@private.com',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-alias', [$mailDomain, $alias]));

        $response->assertForbidden();
    }

    // ── toggleSpamFiltering ──────────────────────────────────────

    public function test_it_can_enable_spam_filtering(): void
    {
        Bus::fake([ToggleSpamFilteringJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'spam_filtering_enabled' => false,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.toggle-spam-filtering', $mailDomain));

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertTrue($mailDomain->spam_filtering_enabled);
        $this->assertEquals('full', $mailDomain->mail_mode->value);

        Bus::assertDispatched(ToggleSpamFilteringJob::class, function ($job) {
            return $job->enable === true;
        });
    }

    public function test_it_can_disable_spam_filtering(): void
    {
        Bus::fake([ToggleSpamFilteringJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'full',
            'spam_filtering_enabled' => true,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.toggle-spam-filtering', $mailDomain));

        $response->assertRedirect();

        $mailDomain->refresh();
        $this->assertFalse($mailDomain->spam_filtering_enabled);
        $this->assertEquals('standard', $mailDomain->mail_mode->value);

        Bus::assertDispatched(ToggleSpamFilteringJob::class, function ($job) {
            return $job->enable === false;
        });
    }

    public function test_it_blocks_spam_filtering_toggle_in_none_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->post(route('mail.toggle-spam-filtering', $mailDomain));

        $response->assertForbidden();
    }

    public function test_it_forbids_toggling_spam_filtering_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->post(route('mail.toggle-spam-filtering', $mailDomain));

        $response->assertForbidden();
    }

    // ── enableWebmail ────────────────────────────────────────────

    public function test_it_can_enable_webmail(): void
    {
        Bus::fake([ToggleWebmailJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'webmail_enabled' => false,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->post(route('mail.enable-webmail', $mailDomain));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Webmail is being enabled. Roundcube will be installed.');

        $mailDomain->refresh();
        $this->assertTrue($mailDomain->webmail_enabled);

        Bus::assertDispatched(ToggleWebmailJob::class, function ($job) {
            return $job->enable === true;
        });
    }

    public function test_it_blocks_enabling_webmail_in_none_mode(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'none',
        ]);

        $response = $this->actingAs($user)->post(route('mail.enable-webmail', $mailDomain));

        $response->assertForbidden();
    }

    public function test_it_forbids_enabling_webmail_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->post(route('mail.enable-webmail', $mailDomain));

        $response->assertForbidden();
    }

    // ── disableWebmail ───────────────────────────────────────────

    public function test_it_can_disable_webmail(): void
    {
        Bus::fake([ToggleWebmailJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'mail_mode' => 'standard',
            'webmail_enabled' => true,
            'status' => 'active',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.disable-webmail', $mailDomain));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Webmail is being disabled.');

        $mailDomain->refresh();
        $this->assertFalse($mailDomain->webmail_enabled);

        Bus::assertDispatched(ToggleWebmailJob::class, function ($job) {
            return $job->enable === false;
        });
    }

    public function test_it_forbids_disabling_webmail_for_other_users_domain(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $otherUser->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $otherUser->id,
            'domain' => 'private.com',
            'mail_mode' => 'standard',
            'webmail_enabled' => true,
        ]);

        $response = $this->actingAs($user)->delete(route('mail.disable-webmail', $mailDomain));

        $response->assertForbidden();
    }

    // ── auth guard ───────────────────────────────────────────────

    public function test_it_requires_auth_for_mail_routes(): void
    {
        $this->get(route('mail.index'))->assertRedirect(route('login'));
        $this->get(route('mail.create-domain'))->assertRedirect(route('login'));
    }

    public function test_it_only_lists_own_mail_domains(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $otherServer = Server::factory()->create(['user_id' => $otherUser->id]);

        MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mine.com',
            'mail_mode' => 'standard',
        ]);

        MailDomain::create([
            'server_id' => $otherServer->id,
            'user_id' => $otherUser->id,
            'domain' => 'theirs.com',
            'mail_mode' => 'standard',
        ]);

        $response = $this->actingAs($user)->get(route('mail.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('mail/index')
            ->has('mailDomains', 1)
            ->where('mailDomains.0.domain', 'mine.com')
        );
    }
}
