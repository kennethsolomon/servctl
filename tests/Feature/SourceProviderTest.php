<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\SourceProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use Tests\TestCase;

final class SourceProviderTest extends TestCase
{
    use RefreshDatabase;

    public function test_index_renders_source_providers_page(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->get(route('source-providers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('source-providers/index')
            ->has('providers', 1)
            ->where('providers.0.id', $provider->id)
        );
    }

    public function test_index_only_shows_own_providers(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        SourceProvider::factory()->create(['user_id' => $user->id]);
        SourceProvider::factory()->create(['user_id' => $other->id]);

        $response = $this->actingAs($user)->get(route('source-providers.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('source-providers/index')
            ->has('providers', 1)
        );
    }

    public function test_unauthenticated_user_is_redirected_to_login(): void
    {
        $response = $this->get(route('source-providers.index'));

        $response->assertRedirect(route('login'));
    }

    public function test_redirect_sends_user_to_github_oauth(): void
    {
        $user = User::factory()->create();

        $mockDriver = Mockery::mock();
        $mockDriver->shouldReceive('scopes')->with(['repo'])->andReturnSelf();
        $mockDriver->shouldReceive('redirect')->andReturn(redirect('https://github.com/login/oauth/authorize'));

        Socialite::shouldReceive('driver')->with('github')->andReturn($mockDriver);

        $response = $this->actingAs($user)->get(route('source-providers.redirect', 'github'));

        $response->assertRedirect('https://github.com/login/oauth/authorize');
    }

    public function test_redirect_returns_404_for_unsupported_provider(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('source-providers.redirect', 'gitlab'));

        $response->assertNotFound();
    }

    public function test_callback_creates_source_provider(): void
    {
        $user = User::factory()->create();

        $mockSocialiteUser = Mockery::mock(SocialiteUser::class);
        $mockSocialiteUser->shouldReceive('getId')->andReturn('12345');
        $mockSocialiteUser->shouldReceive('getName')->andReturn('John Doe');
        $mockSocialiteUser->shouldReceive('getNickname')->andReturn('johndoe');
        $mockSocialiteUser->token = 'github-token-abc';
        $mockSocialiteUser->refreshToken = null;
        $mockSocialiteUser->expiresIn = null;

        $mockDriver = Mockery::mock();
        $mockDriver->shouldReceive('user')->andReturn($mockSocialiteUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($mockDriver);

        $response = $this->actingAs($user)->get(route('source-providers.callback', 'github'));

        $response->assertRedirect(route('source-providers.index'));
        $response->assertSessionHas('flash.message', 'GitHub account connected.');

        $this->assertDatabaseHas('source_providers', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_user_id' => '12345',
            'name' => 'John Doe',
            'nickname' => 'johndoe',
        ]);
    }

    public function test_callback_updates_existing_source_provider(): void
    {
        $user = User::factory()->create();

        SourceProvider::factory()->create([
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_user_id' => '12345',
            'name' => 'Old Name',
            'nickname' => 'oldnick',
        ]);

        $mockSocialiteUser = Mockery::mock(SocialiteUser::class);
        $mockSocialiteUser->shouldReceive('getId')->andReturn('12345');
        $mockSocialiteUser->shouldReceive('getName')->andReturn('New Name');
        $mockSocialiteUser->shouldReceive('getNickname')->andReturn('newnick');
        $mockSocialiteUser->token = 'new-token';
        $mockSocialiteUser->refreshToken = null;
        $mockSocialiteUser->expiresIn = null;

        $mockDriver = Mockery::mock();
        $mockDriver->shouldReceive('user')->andReturn($mockSocialiteUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($mockDriver);

        $response = $this->actingAs($user)->get(route('source-providers.callback', 'github'));

        $response->assertRedirect(route('source-providers.index'));

        $this->assertDatabaseCount('source_providers', 1);
        $this->assertDatabaseHas('source_providers', [
            'user_id' => $user->id,
            'provider' => 'github',
            'provider_user_id' => '12345',
            'name' => 'New Name',
            'nickname' => 'newnick',
        ]);
    }

    public function test_callback_returns_404_for_unsupported_provider(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('source-providers.callback', 'gitlab'));

        $response->assertNotFound();
    }

    public function test_callback_uses_nickname_when_name_is_null(): void
    {
        $user = User::factory()->create();

        $mockSocialiteUser = Mockery::mock(SocialiteUser::class);
        $mockSocialiteUser->shouldReceive('getId')->andReturn('99999');
        $mockSocialiteUser->shouldReceive('getName')->andReturn(null);
        $mockSocialiteUser->shouldReceive('getNickname')->andReturn('nicknameonly');
        $mockSocialiteUser->token = 'token-xyz';
        $mockSocialiteUser->refreshToken = null;
        $mockSocialiteUser->expiresIn = null;

        $mockDriver = Mockery::mock();
        $mockDriver->shouldReceive('user')->andReturn($mockSocialiteUser);

        Socialite::shouldReceive('driver')->with('github')->andReturn($mockDriver);

        $response = $this->actingAs($user)->get(route('source-providers.callback', 'github'));

        $response->assertRedirect(route('source-providers.index'));

        $this->assertDatabaseHas('source_providers', [
            'user_id' => $user->id,
            'name' => 'nicknameonly',
        ]);
    }

    public function test_repositories_returns_json_list(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        Http::fake([
            'api.github.com/user/repos*' => Http::response([
                [
                    'id' => 1,
                    'full_name' => 'johndoe/my-repo',
                    'clone_url' => 'https://github.com/johndoe/my-repo.git',
                    'default_branch' => 'main',
                    'private' => false,
                ],
                [
                    'id' => 2,
                    'full_name' => 'johndoe/private-repo',
                    'clone_url' => 'https://github.com/johndoe/private-repo.git',
                    'default_branch' => 'develop',
                    'private' => true,
                ],
            ], 200),
        ]);

        $response = $this->actingAs($user)->getJson(route('source-providers.repositories', $provider));

        $response->assertOk();
        $response->assertJsonCount(2);
        $response->assertJsonFragment(['full_name' => 'johndoe/my-repo']);
        $response->assertJsonFragment(['full_name' => 'johndoe/private-repo']);
    }

    public function test_repositories_returns_502_when_github_api_fails(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        Http::fake([
            'api.github.com/user/repos*' => Http::response([], 401),
        ]);

        $response = $this->actingAs($user)->getJson(route('source-providers.repositories', $provider));

        $response->assertStatus(502);
    }

    public function test_repositories_forbidden_for_other_users_provider(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other)->getJson(route('source-providers.repositories', $provider));

        $response->assertForbidden();
    }

    public function test_destroy_deletes_source_provider(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $response = $this->actingAs($user)->delete(route('source-providers.destroy', $provider));

        $response->assertRedirect();
        $response->assertSessionHas('flash.message', 'Source provider disconnected.');
        $this->assertDatabaseMissing('source_providers', ['id' => $provider->id]);
    }

    public function test_destroy_forbidden_for_other_users_provider(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other)->delete(route('source-providers.destroy', $provider));

        $response->assertForbidden();
        $this->assertDatabaseHas('source_providers', ['id' => $provider->id]);
    }

    public function test_unauthenticated_user_cannot_access_repositories(): void
    {
        $provider = SourceProvider::factory()->create();

        $response = $this->getJson(route('source-providers.repositories', $provider));

        $response->assertUnauthorized();
    }

    public function test_unauthenticated_user_cannot_destroy_provider(): void
    {
        $provider = SourceProvider::factory()->create();

        $response = $this->delete(route('source-providers.destroy', $provider));

        $response->assertRedirect(route('login'));
    }

    // ── branches() endpoint (Phase 21) ───────────────────────────

    public function test_branches_returns_json_list(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        Http::fake([
            'api.github.com/repos/johndoe/my-repo/branches*' => Http::response([
                ['name' => 'main'],
                ['name' => 'develop'],
                ['name' => 'feature/new-feature'],
            ], 200),
        ]);

        $response = $this->actingAs($user)->getJson(
            route('source-providers.branches', [
                'sourceProvider' => $provider,
                'owner' => 'johndoe',
                'repo' => 'my-repo',
            ])
        );

        $response->assertOk();
        $response->assertJsonCount(3);
        $response->assertJsonFragment(['name' => 'main']);
        $response->assertJsonFragment(['name' => 'develop']);
    }

    public function test_branches_returns_502_when_github_api_fails(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        Http::fake([
            'api.github.com/repos/johndoe/my-repo/branches*' => Http::response([], 401),
        ]);

        $response = $this->actingAs($user)->getJson(
            route('source-providers.branches', [
                'sourceProvider' => $provider,
                'owner' => 'johndoe',
                'repo' => 'my-repo',
            ])
        );

        $response->assertStatus(502);
    }

    public function test_branches_forbidden_for_other_users_provider(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $owner->id]);

        $response = $this->actingAs($other)->getJson(
            route('source-providers.branches', [
                'sourceProvider' => $provider,
                'owner' => 'johndoe',
                'repo' => 'my-repo',
            ])
        );

        $response->assertForbidden();
    }

    public function test_unauthenticated_user_cannot_access_branches(): void
    {
        $provider = SourceProvider::factory()->create();

        $response = $this->getJson(
            route('source-providers.branches', [
                'sourceProvider' => $provider,
                'owner' => 'johndoe',
                'repo' => 'my-repo',
            ])
        );

        $response->assertUnauthorized();
    }

    public function test_branches_rejects_invalid_owner_param(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $url = "/source-providers/{$provider->id}/repos/owner%21%40%23/my-repo/branches";

        $response = $this->actingAs($user)->getJson($url);

        $response->assertUnprocessable();
    }

    public function test_branches_rejects_invalid_repo_param(): void
    {
        $user = User::factory()->create();
        $provider = SourceProvider::factory()->create(['user_id' => $user->id]);

        $url = "/source-providers/{$provider->id}/repos/johndoe/repo%21%40%23/branches";

        $response = $this->actingAs($user)->getJson($url);

        $response->assertUnprocessable();
    }
}
