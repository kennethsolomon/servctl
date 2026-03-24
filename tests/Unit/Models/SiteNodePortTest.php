<?php

declare(strict_types=1);

namespace Tests\Unit\Models;

use App\Models\Site;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class SiteNodePortTest extends TestCase
{
    use RefreshDatabase;

    public function test_get_node_port_returns_3000_plus_site_id(): void
    {
        $site = Site::factory()->create();

        $this->assertSame(3000 + $site->id, $site->getNodePort());
    }

    public function test_get_reverb_port_returns_8080_plus_site_id(): void
    {
        $site = Site::factory()->create();

        $this->assertSame(8080 + $site->id, $site->getReverbPort());
    }

    public function test_different_sites_have_different_ports(): void
    {
        $site1 = Site::factory()->create();
        $site2 = Site::factory()->create();

        $this->assertNotSame($site1->getNodePort(), $site2->getNodePort());
        $this->assertNotSame($site1->getReverbPort(), $site2->getReverbPort());
    }
}
