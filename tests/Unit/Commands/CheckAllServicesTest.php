<?php

declare(strict_types=1);

namespace Tests\Unit\Commands;

use App\Models\Server;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class CheckAllServicesTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_checks_active_and_offline_servers(): void
    {
        Server::factory()->create(['status' => 'active']);
        Server::factory()->create(['status' => 'offline']);
        Server::factory()->create(['status' => 'pending']);

        // CheckServiceStatus lazy-loads sshKey; allow it since servers have no keys
        Model::preventLazyLoading(false);

        $this->artisan('services:check')
            ->expectsOutputToContain('Checked services on 2 server(s).')
            ->assertExitCode(0);

        Model::preventLazyLoading(true);
    }

    public function test_it_reports_zero_when_no_active_or_offline_servers(): void
    {
        Server::factory()->create(['status' => 'pending']);

        $this->artisan('services:check')
            ->expectsOutputToContain('Checked services on 0 server(s).')
            ->assertExitCode(0);
    }
}
