<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\MailAlias;
use App\Models\Mailbox;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        ]);

        $response = $this->actingAs($user)->get(route('mail.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('mail/index')
            ->has('mailDomains', 1)
            ->where('mailDomains.0.id', $mailDomain->id)
        );
    }

    public function test_it_can_create_a_mail_domain(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->post(route('mail.store-domain'), [
            'domain' => 'mail.example.com',
            'server_id' => $server->id,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mail_domains', [
            'user_id' => $user->id,
            'server_id' => $server->id,
            'domain' => 'mail.example.com',
        ]);
    }

    public function test_it_can_view_mail_domain_detail(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mail.example.com',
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
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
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

    public function test_it_can_create_a_mail_alias(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
        ]);

        $response = $this->actingAs($user)->post(route('mail.store-alias', $mailDomain), [
            'source' => 'info',
            'destination' => 'admin@example.com',
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('mail_aliases', [
            'mail_domain_id' => $mailDomain->id,
            'source' => 'info',
            'destination' => 'admin@example.com',
        ]);
    }

    public function test_it_can_delete_a_mail_domain(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);

        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'delete-me.com',
        ]);

        $response = $this->actingAs($user)->delete(route('mail.destroy-domain', $mailDomain));

        $response->assertRedirect(route('mail.index'));
        $this->assertDatabaseMissing('mail_domains', ['id' => $mailDomain->id]);
    }
}
