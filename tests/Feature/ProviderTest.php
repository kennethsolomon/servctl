<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
}
