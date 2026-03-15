<?php

/**
 * Override dns_get_record in the controller namespace to make DNS verification testable.
 *
 * PHP resolves unqualified function calls in the calling namespace first, so defining
 * dns_get_record() here shadows the global built-in for all code in App\Http\Controllers.
 *
 * Safety: When $dnsOverrides has no match for a hostname, the call falls through to the
 * real \dns_get_record(). The static $dnsOverrides array is cleared in tearDown().
 *
 * Limitation: This override is process-wide once loaded. It works correctly because the
 * fallthrough ensures non-test DNS lookups behave normally.
 */

namespace App\Http\Controllers;

use Tests\Feature\DnsVerificationTest;

function dns_get_record(string $hostname, int $type = DNS_A): array|false
{
    $mockData = DnsVerificationTest::$dnsOverrides[$hostname . ':' . $type] ?? null;

    if ($mockData !== null) {
        return $mockData;
    }

    return \dns_get_record($hostname, $type);
}

namespace Tests\Feature;

use App\Enums\MailMode;
use App\Jobs\RequestMailCertificateJob;
use App\Models\MailDomain;
use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

final class DnsVerificationTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, array<int, array<string, mixed>>> */
    public static array $dnsOverrides = [];

    protected function tearDown(): void
    {
        self::$dnsOverrides = [];
        parent::tearDown();
    }

    // ── SiteController::checkDns — DNS matches server IP ────────

    public function test_check_dns_sets_verified_true_when_a_record_matches_server_ip(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '93.184.216.34']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'domain' => 'verified-dns.example.com',
            'dns_verified' => false,
        ]);

        self::$dnsOverrides['verified-dns.example.com:' . DNS_A] = [
            ['ip' => '93.184.216.34', 'type' => 'A'],
        ];

        $response = $this->actingAs($user)->post(
            route('projects.sites.check-dns', [$project, $site])
        );

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'DNS verified. Your domain points to the correct server.');
        $this->assertTrue($site->fresh()->dns_verified);
    }

    public function test_check_dns_iterates_records_and_finds_match(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.99']);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'project_id' => $project->id,
            'domain' => 'multi-record.example.com',
            'dns_verified' => false,
        ]);

        // Multiple A records — the second one matches
        self::$dnsOverrides['multi-record.example.com:' . DNS_A] = [
            ['ip' => '192.168.1.1', 'type' => 'A'],
            ['ip' => '10.0.0.99', 'type' => 'A'],
        ];

        $this->actingAs($user)->post(route('projects.sites.check-dns', [$project, $site]));

        $this->assertTrue($site->fresh()->dns_verified);
    }

    // ── MailController::verifyDns — SPF, DMARC, DKIM found ─────

    public function test_mail_verify_dns_passes_when_all_records_present(): void
    {
        Bus::fake([RequestMailCertificateJob::class]);

        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id, 'ip' => '10.0.0.1']);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'mail-pass.example.com',
            'status' => 'active',
            'mail_mode' => MailMode::Standard,
            'mail_server_provisioned' => true,
            'dkim_key' => 'v=DKIM1; k=rsa; p=MIIBIjANBg...',
        ]);

        // MX record
        self::$dnsOverrides['mail-pass.example.com:' . DNS_MX] = [
            ['host' => 'mail-pass.example.com', 'type' => 'MX', 'target' => 'mail.mail-pass.example.com'],
        ];

        // SPF record
        self::$dnsOverrides['mail-pass.example.com:' . DNS_TXT] = [
            ['txt' => 'v=spf1 ip4:10.0.0.1 -all', 'type' => 'TXT'],
        ];

        // DMARC record
        self::$dnsOverrides['_dmarc.mail-pass.example.com:' . DNS_TXT] = [
            ['txt' => 'v=DMARC1; p=none;', 'type' => 'TXT'],
        ];

        // DKIM record
        self::$dnsOverrides['default._domainkey.mail-pass.example.com:' . DNS_TXT] = [
            ['txt' => 'v=DKIM1; k=rsa; p=MIIBIjANBg...', 'type' => 'TXT'],
        ];

        $response = $this->actingAs($user)->post(
            route('mail.verify-dns', $mailDomain)
        );

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'DNS verification passed. All records configured correctly. TLS certificate is being requested.');
        $this->assertTrue($mailDomain->fresh()->dns_verified);

        Bus::assertDispatched(RequestMailCertificateJob::class);
    }

    public function test_mail_verify_dns_finds_spf_record(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'spf-test.example.com',
            'status' => 'active',
            'mail_mode' => MailMode::Standard,
        ]);

        // SPF present, DMARC missing
        self::$dnsOverrides['spf-test.example.com:' . DNS_MX] = [];
        self::$dnsOverrides['spf-test.example.com:' . DNS_TXT] = [
            ['txt' => 'v=spf1 include:_spf.google.com ~all'],
        ];
        self::$dnsOverrides['_dmarc.spf-test.example.com:' . DNS_TXT] = [];

        $response = $this->actingAs($user)->post(
            route('mail.verify-dns', $mailDomain)
        );

        $response->assertRedirect();
        // Should contain "SPF: found" and "DMARC: missing"
        $response->assertSessionHas('flash.message');
        $this->assertFalse($mailDomain->fresh()->dns_verified);
    }

    public function test_mail_verify_dns_finds_dmarc_record(): void
    {
        $user = User::factory()->create();
        $server = Server::factory()->create(['user_id' => $user->id]);
        $mailDomain = MailDomain::create([
            'server_id' => $server->id,
            'user_id' => $user->id,
            'domain' => 'dmarc-test.example.com',
            'status' => 'active',
            'mail_mode' => MailMode::Standard,
        ]);

        self::$dnsOverrides['dmarc-test.example.com:' . DNS_MX] = [];
        self::$dnsOverrides['dmarc-test.example.com:' . DNS_TXT] = [];
        self::$dnsOverrides['_dmarc.dmarc-test.example.com:' . DNS_TXT] = [
            ['txt' => 'v=DMARC1; p=reject;'],
        ];

        $this->actingAs($user)->post(route('mail.verify-dns', $mailDomain));

        // DMARC found but SPF/MX missing, so not fully verified
        $this->assertFalse($mailDomain->fresh()->dns_verified);
    }

}
