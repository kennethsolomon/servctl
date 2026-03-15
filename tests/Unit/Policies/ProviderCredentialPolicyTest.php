<?php

declare(strict_types=1);

namespace Tests\Unit\Policies;

use App\Models\ProviderCredential;
use App\Models\User;
use App\Policies\ProviderCredentialPolicy;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class ProviderCredentialPolicyTest extends TestCase
{
    use RefreshDatabase;

    private ProviderCredentialPolicy $policy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->policy = new ProviderCredentialPolicy;
    }

    private function createCredential(User $user): ProviderCredential
    {
        return ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => encrypt('test-key'),
            'label' => 'My DO Key',
        ]);
    }

    public function test_owner_can_view_credential(): void
    {
        $user = User::factory()->create();
        $credential = $this->createCredential($user);

        $this->assertTrue($this->policy->view($user, $credential));
    }

    public function test_non_owner_cannot_view_credential(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $credential = $this->createCredential($owner);

        $this->assertFalse($this->policy->view($user, $credential));
    }

    public function test_owner_can_update_credential(): void
    {
        $user = User::factory()->create();
        $credential = $this->createCredential($user);

        $this->assertTrue($this->policy->update($user, $credential));
    }

    public function test_non_owner_cannot_update_credential(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $credential = $this->createCredential($owner);

        $this->assertFalse($this->policy->update($user, $credential));
    }

    public function test_owner_can_delete_credential(): void
    {
        $user = User::factory()->create();
        $credential = $this->createCredential($user);

        $this->assertTrue($this->policy->delete($user, $credential));
    }

    public function test_non_owner_cannot_delete_credential(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $credential = $this->createCredential($owner);

        $this->assertFalse($this->policy->delete($user, $credential));
    }
}
