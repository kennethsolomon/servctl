<?php

declare(strict_types=1);

namespace Tests\Unit\Jobs;

use App\Actions\RequestMailCertificate;
use App\Jobs\RequestMailCertificateJob;
use App\Models\MailDomain;
use App\Models\Server;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Mockery;
use RuntimeException;
use Tests\TestCase;

final class RequestMailCertificateJobHandleTest extends TestCase
{
    use RefreshDatabase;

    public function test_handle_calls_request_mail_certificate_action(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);

        $mockAction = Mockery::mock(RequestMailCertificate::class);
        $mockAction->shouldReceive('execute')
            ->with(Mockery::on(fn (MailDomain $md) => $md->id === $mailDomain->id))
            ->once();

        $this->instance(RequestMailCertificate::class, $mockAction);

        $job = new RequestMailCertificateJob($mailDomain);
        app()->call([$job, 'handle']);
    }

    public function test_handle_catches_exception_and_logs_error(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'example.com',
            'status' => 'active',
        ]);

        Log::shouldReceive('error')
            ->with('Mail TLS certificate request failed', Mockery::on(function (array $context) use ($mailDomain) {
                return $context['mail_domain_id'] === $mailDomain->id
                    && $context['error'] === 'SSH connection failed';
            }))
            ->once();

        $mockAction = Mockery::mock(RequestMailCertificate::class);
        $mockAction->shouldReceive('execute')
            ->once()
            ->andThrow(new RuntimeException('SSH connection failed'));

        $this->instance(RequestMailCertificate::class, $mockAction);

        $job = new RequestMailCertificateJob($mailDomain);
        app()->call([$job, 'handle']);
    }
}
