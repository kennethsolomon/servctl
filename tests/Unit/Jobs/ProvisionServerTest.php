<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Jobs\ProvisionServer;
use App\Models\ProviderCredential;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

final class ProvisionServerTest extends TestCase
{
    use RefreshDatabase;

    public function test_job_can_be_dispatched(): void
    {
        Queue::fake();

        $user = User::factory()->create();
        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'digitalocean',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
            'label' => 'My DO Account',
        ]);

        ProvisionServer::dispatch($user->id, $credential, 'nyc1', 's-1vcpu-1gb', 'test-server');

        Queue::assertPushed(ProvisionServer::class, function (ProvisionServer $job) use ($user, $credential) {
            return $job->userId === $user->id
                && $job->credential->id === $credential->id
                && $job->region === 'nyc1'
                && $job->plan === 's-1vcpu-1gb'
                && $job->name === 'test-server';
        });
    }

    public function test_job_has_correct_properties(): void
    {
        $user = User::factory()->create();
        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'hetzner',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
            'label' => 'My Hetzner Account',
        ]);

        $job = new ProvisionServer($user->id, $credential, 'fsn1', 'cx11', 'my-server');

        $this->assertSame($user->id, $job->userId);
        $this->assertSame($credential->id, $job->credential->id);
        $this->assertSame('fsn1', $job->region);
        $this->assertSame('cx11', $job->plan);
        $this->assertSame('my-server', $job->name);
    }

    public function test_job_can_be_serialized(): void
    {
        $user = User::factory()->create();
        $credential = ProviderCredential::create([
            'user_id' => $user->id,
            'provider' => 'vultr',
            'api_key_encrypted' => Crypt::encryptString('test-api-key'),
            'label' => 'My Vultr Account',
        ]);

        $job = new ProvisionServer($user->id, $credential, 'ewr', 'vc2-1c-1gb', 'prod-server');

        $serialized = serialize($job);
        $unserialized = unserialize($serialized);

        $this->assertInstanceOf(ProvisionServer::class, $unserialized);
        $this->assertSame($user->id, $unserialized->userId);
        $this->assertSame($credential->id, $unserialized->credential->id);
        $this->assertSame('ewr', $unserialized->region);
        $this->assertSame('vc2-1c-1gb', $unserialized->plan);
        $this->assertSame('prod-server', $unserialized->name);
    }
}
