<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use App\Policies\MailDomainPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class MailDomainPolicyTest extends TestCase
{
    use RefreshDatabase;

    private MailDomainPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new MailDomainPolicy;
    }

    private function createMailDomain(User $user): MailDomain
    {
        $server = Server::factory()->create(['user_id' => $user->id]);

        return MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mail.example.com',
            'status' => 'active',
        ]);
    }

    public function test_owner_can_view_mail_domain(): void
    {
        $user = User::factory()->create();
        $mailDomain = $this->createMailDomain($user);

        $this->assertTrue($this->policy->view($user, $mailDomain));
    }

    public function test_non_owner_cannot_view_mail_domain(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $mailDomain = $this->createMailDomain($owner);

        $this->assertFalse($this->policy->view($user, $mailDomain));
    }

    public function test_owner_can_update_mail_domain(): void
    {
        $user = User::factory()->create();
        $mailDomain = $this->createMailDomain($user);

        $this->assertTrue($this->policy->update($user, $mailDomain));
    }

    public function test_non_owner_cannot_update_mail_domain(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $mailDomain = $this->createMailDomain($owner);

        $this->assertFalse($this->policy->update($user, $mailDomain));
    }

    public function test_owner_can_delete_mail_domain(): void
    {
        $user = User::factory()->create();
        $mailDomain = $this->createMailDomain($user);

        $this->assertTrue($this->policy->delete($user, $mailDomain));
    }

    public function test_non_owner_cannot_delete_mail_domain(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $mailDomain = $this->createMailDomain($owner);

        $this->assertFalse($this->policy->delete($user, $mailDomain));
    }
}
