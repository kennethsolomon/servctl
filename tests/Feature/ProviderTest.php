<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Jobs\ProvisionServer;
use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class ProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_can_list_provider_credentials(): void
    {
        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-api-key-12345678'),
            'label' => 'My DO Account',
        ]);

        $response = $this->actingAs($user)->get(route('providers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('providers/index')
            ->has('credentials', 1)
            ->where('credentials.0.id', $credential->id)
            ->where('credentials.0.provider', 'digitalocean')
        );
    }

    public function test_it_can_store_a_provider_credential_encrypted(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('providers.store'), [
            'provider' => 'vultr',
            'api_key' => 'vultr-secret-api-key-abcdef',
            'label' => 'Vultr Production',
        ]);

        $response->assertRedirect();

        $credential = ProviderCredential::where('user_id', $user->id)->first();
        $this->assertNotNull($credential);
        $this->assertSame('vultr', $credential->provider);
        $this->assertSame('Vultr Production', $credential->label);
        $this->assertSame('vultr-secret-api-key-abcdef', Crypt::decryptString($credential->api_key_encrypted));
    }

    public function test_it_can_delete_a_provider_credential(): void
    {
        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'hetzner',
            'api_key_encrypted' => Crypt::encryptString('hetzner-key'),
            'label' => 'Hetzner',
        ]);

        $response = $this->actingAs($user)->delete(route('providers.destroy', $credential));

        $response->assertRedirect();
        $this->assertDatabaseMissing('provider_credentials', ['id' => $credential->id]);
    }

    public function test_unauthenticated_user_is_redirected_to_login_for_index(): void
    {
        $response = $this->get(route('providers.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_is_redirected_to_login_for_store(): void
    {
        $response = $this->post(route('providers.store'), [
            'provider' => 'digitalocean',
            'api_key' => 'some-key',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_is_redirected_to_login_for_create_server(): void
    {
        $response = $this->post(route('providers.create-server'), [
            'provider_credential_id' => 1,
            'region' => 'nyc1',
            'plan' => 's-1vcpu-1gb',
            'name' => 'test-server',
        ]);

        $response->assertRedirect(route('login'));
    }

    public function test_user_cannot_delete_another_users_credential(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $owner->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'Owner Credential',
        ]);

        $response = $this->actingAs($other)->delete(route('providers.destroy', $credential));

        $response->assertForbidden();
        $this->assertDatabaseHas('provider_credentials', ['id' => $credential->id]);
    }

    public function test_store_validates_provider_must_be_supported(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('providers.store'), [
            'provider' => 'aws',
            'api_key' => 'some-key',
        ]);

        $response->assertSessionHasErrors('provider');
    }

    public function test_store_validates_api_key_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('providers.store'), [
            'provider' => 'digitalocean',
        ]);

        $response->assertSessionHasErrors('api_key');
    }

    public function test_store_validates_provider_is_required(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('providers.store'), [
            'api_key' => 'some-key',
        ]);

        $response->assertSessionHasErrors('provider');
    }

    public function test_create_server_dispatches_provision_server_job(): void
    {
        Bus::fake();

        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'DO Account',
        ]);

        $response = $this->actingAs($user)->post(route('providers.create-server'), [
            'provider_credential_id' => $credential->id,
            'region' => 'nyc1',
            'plan' => 's-1vcpu-1gb',
            'name' => 'my-server',
        ]);

        $response->assertRedirect(route('servers.index'));
        $response->assertSessionHas('flash.message', 'Server provisioning has been queued.');

        Bus::assertDispatched(ProvisionServer::class, function (ProvisionServer $job) use ($user, $credential) {
            return $job->userId === $user->id
                && $job->credential->id === $credential->id
                && $job->region === 'nyc1'
                && $job->plan === 's-1vcpu-1gb'
                && $job->name === 'my-server';
        });
    }

    public function test_create_server_validates_region_is_required(): void
    {
        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'DO',
        ]);

        $response = $this->actingAs($user)->post(route('providers.create-server'), [
            'provider_credential_id' => $credential->id,
            'plan' => 's-1vcpu-1gb',
            'name' => 'my-server',
        ]);

        $response->assertSessionHasErrors('region');
    }

    public function test_create_server_validates_plan_is_required(): void
    {
        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'DO',
        ]);

        $response = $this->actingAs($user)->post(route('providers.create-server'), [
            'provider_credential_id' => $credential->id,
            'region' => 'nyc1',
            'name' => 'my-server',
        ]);

        $response->assertSessionHasErrors('plan');
    }

    public function test_create_server_validates_name_is_required(): void
    {
        $user = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'DO',
        ]);

        $response = $this->actingAs($user)->post(route('providers.create-server'), [
            'provider_credential_id' => $credential->id,
            'region' => 'nyc1',
            'plan' => 's-1vcpu-1gb',
        ]);

        $response->assertSessionHasErrors('name');
    }

    public function test_create_server_validates_credential_belongs_to_user(): void
    {
        Bus::fake();

        $owner = User::factory()->create();
        $other = User::factory()->create();

        $credential = ProviderCredential::create([
            'user_id' => $owner->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-key'),
            'label' => 'Owner DO',
        ]);

        $response = $this->actingAs($other)->post(route('providers.create-server'), [
            'provider_credential_id' => $credential->id,
            'region' => 'nyc1',
            'plan' => 's-1vcpu-1gb',
            'name' => 'stolen-server',
        ]);

        $response->assertSessionHasErrors('provider_credential_id');
        Bus::assertNotDispatched(ProvisionServer::class);
    }

    public function test_create_server_validates_credential_must_exist(): void
    {
        Bus::fake();

        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('providers.create-server'), [
            'provider_credential_id' => 99999,
            'region' => 'nyc1',
            'plan' => 's-1vcpu-1gb',
            'name' => 'my-server',
        ]);

        $response->assertSessionHasErrors('provider_credential_id');
        Bus::assertNotDispatched(ProvisionServer::class);
    }

    public function test_index_masks_api_keys(): void
    {
        $user = User::factory()->create();

        ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('do-api-key-12345678'),
            'label' => 'DO',
        ]);

        $response = $this->actingAs($user)->get(route('providers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('providers/index')
            ->has('credentials', 1)
            ->where('credentials.0.masked_key', '****5678')
        );
    }
}
