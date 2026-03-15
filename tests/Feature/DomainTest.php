<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Project;
use App\Models\Server;
use App\Models\Site;
use App\Models\SiteDomain;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

final class DomainTest extends TestCase
{
    use RefreshDatabase;

    private function createSiteForUser(User $user): array
    {
        $server = Server::factory()->create(['user_id' => $user->id]);
        $project = Project::factory()->create(['user_id' => $user->id]);
        $site = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server->id,
            'project_id' => $project->id,
        ]);

        return [$project, $site];
    }

    // ── Authentication ──────────────────────────────────────────

    public function test_unauthenticated_user_cannot_access_domains_index(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->get(route('projects.sites.domains.index', [$project, $site]));

        $response->assertRedirect(route('login'));
    }

    public function test_unauthenticated_user_cannot_store_domain(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => 'example.com',
        ]);

        $response->assertRedirect(route('login'));
    }

    // ── Authorization ───────────────────────────────────────────

    public function test_user_cannot_view_domains_for_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);

        $response = $this->actingAs($intruder)->get(route('projects.sites.domains.index', [$project, $site]));

        $response->assertForbidden();
    }

    public function test_user_cannot_store_domain_on_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);

        $response = $this->actingAs($intruder)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => 'hacked.com',
        ]);

        $response->assertForbidden();
    }

    public function test_user_cannot_update_domain_on_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'owned.com',
        ]);

        $response = $this->actingAs($intruder)->put(route('projects.sites.domains.update', [$project, $site, $domain]), [
            'force_https' => false,
        ]);

        $response->assertForbidden();
    }

    public function test_user_cannot_delete_domain_on_another_users_site(): void
    {
        $owner = User::factory()->create();
        $intruder = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($owner);
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'owned.com',
        ]);

        $response = $this->actingAs($intruder)->delete(route('projects.sites.domains.destroy', [$project, $site, $domain]));

        $response->assertForbidden();
    }

    // ── Index ───────────────────────────────────────────────────

    public function test_it_renders_domains_index_page(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        SiteDomain::create(['site_id' => $site->id, 'domain' => 'example.com']);
        SiteDomain::create(['site_id' => $site->id, 'domain' => 'www.example.com']);

        $response = $this->actingAs($user)->get(route('projects.sites.domains.index', [$project, $site]));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('projects/sites/domains')
            ->has('project')
            ->has('site')
            ->has('domains', 2)
        );
    }

    // ── Store ───────────────────────────────────────────────────

    public function test_it_can_add_a_domain(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => 'myapp.example.com',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_domains', [
            'site_id' => $site->id,
            'domain' => 'myapp.example.com',
        ]);
    }

    public function test_store_validates_domain_is_required(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), []);

        $response->assertSessionHasErrors('domain');
    }

    public function test_store_validates_domain_max_length(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => str_repeat('a', 256),
        ]);

        $response->assertSessionHasErrors('domain');
    }

    public function test_store_validates_domain_must_be_unique(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        SiteDomain::create(['site_id' => $site->id, 'domain' => 'taken.com']);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => 'taken.com',
        ]);

        $response->assertSessionHasErrors('domain');
    }

    public function test_store_validates_domain_format(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => '!!!invalid!!!',
        ]);

        $response->assertSessionHasErrors('domain');
    }

    public function test_store_accepts_valid_ip_address(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => '192.168.1.1',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_domains', [
            'site_id' => $site->id,
            'domain' => '192.168.1.1',
        ]);
    }

    public function test_store_accepts_subdomain(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $response = $this->actingAs($user)->post(route('projects.sites.domains.store', [$project, $site]), [
            'domain' => 'api.staging.example.com',
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_domains', [
            'site_id' => $site->id,
            'domain' => 'api.staging.example.com',
        ]);
    }

    // ── Update ──────────────────────────────────────────────────

    public function test_it_can_update_domain_settings(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'example.com',
            'force_https' => true,
            'www_redirect' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.domains.update', [$project, $site, $domain]), [
            'force_https' => false,
            'www_redirect' => true,
        ]);

        $response->assertRedirect();
        $this->assertDatabaseHas('site_domains', [
            'id' => $domain->id,
            'force_https' => false,
            'www_redirect' => true,
        ]);
    }

    public function test_update_sets_primary_and_clears_others(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $domain1 = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'primary.com',
            'is_primary' => true,
        ]);

        $domain2 = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'secondary.com',
            'is_primary' => false,
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.domains.update', [$project, $site, $domain2]), [
            'is_primary' => true,
        ]);

        $response->assertRedirect();

        $this->assertDatabaseHas('site_domains', [
            'id' => $domain1->id,
            'is_primary' => false,
        ]);
        $this->assertDatabaseHas('site_domains', [
            'id' => $domain2->id,
            'is_primary' => true,
        ]);
    }

    public function test_update_rejects_domain_not_belonging_to_site(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $server2 = Server::factory()->create(['user_id' => $user->id]);
        $otherSite = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server2->id,
            'project_id' => $project->id,
        ]);

        $otherDomain = SiteDomain::create([
            'site_id' => $otherSite->id,
            'domain' => 'other-site.com',
        ]);

        $response = $this->actingAs($user)->put(route('projects.sites.domains.update', [$project, $site, $otherDomain]), [
            'force_https' => false,
        ]);

        $response->assertNotFound();
    }

    // ── Destroy ─────────────────────────────────────────────────

    public function test_it_can_delete_a_domain(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);
        $domain = SiteDomain::create([
            'site_id' => $site->id,
            'domain' => 'delete-me.com',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.sites.domains.destroy', [$project, $site, $domain]));

        $response->assertRedirect();
        $this->assertDatabaseMissing('site_domains', ['id' => $domain->id]);
    }

    public function test_destroy_rejects_domain_not_belonging_to_site(): void
    {
        $user = User::factory()->create();
        [$project, $site] = $this->createSiteForUser($user);

        $server2 = Server::factory()->create(['user_id' => $user->id]);
        $otherSite = Site::factory()->create([
            'user_id' => $user->id,
            'server_id' => $server2->id,
            'project_id' => $project->id,
        ]);

        $otherDomain = SiteDomain::create([
            'site_id' => $otherSite->id,
            'domain' => 'wrong-site.com',
        ]);

        $response = $this->actingAs($user)->delete(route('projects.sites.domains.destroy', [$project, $site, $otherDomain]));

        $response->assertNotFound();
        $this->assertDatabaseHas('site_domains', ['id' => $otherDomain->id]);
    }
}
